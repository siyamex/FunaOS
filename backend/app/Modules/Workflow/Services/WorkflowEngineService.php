<?php

namespace App\Modules\Workflow\Services;

use App\Core\Notifications\Services\NotificationService;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Workflow\Models\Workflow;
use App\Modules\Workflow\Models\WorkflowExecution;
use Illuminate\Support\Facades\Http;

final class WorkflowEngineService
{
    private const MAX_STEPS = 25;

    public function __construct(private readonly NotificationService $notifications) {}

    public function execute(
        Workflow $workflow,
        array $payload,
        User $actor,
        bool $dryRun = false,
        ?string $idempotencyKey = null,
    ): WorkflowExecution {
        if (! $dryRun && ! $workflow->is_published) {
            throw new DomainException('Workflow must be published before live execution (or use dry_run=true).', 'WORKFLOW_NOT_PUBLISHED', 422);
        }

        if ($idempotencyKey !== null) {
            $existing = WorkflowExecution::query()
                ->where('workflow_id', $workflow->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $logs = [];
        $stepCount = 0;

        foreach ($workflow->nodes as $node) {
            $stepCount++;
            if ($stepCount > self::MAX_STEPS) {
                $logs[] = ['node_id' => $node['id'] ?? 'limit', 'status' => 'halted', 'reason' => 'Execution step limit reached'];
                break;
            }

            $type = $node['type'] ?? 'noop';
            $config = $node['config'] ?? [];

            if ($type === 'condition') {
                $passed = $this->evaluateCondition($config, $payload);
                $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'condition', 'passed' => $passed];
                if (! $passed) {
                    break;
                }
            } elseif ($type === 'send_notification') {
                if (! $dryRun) {
                    $this->notifications->send(
                        recipient: $actor,
                        title: $config['title'] ?? $workflow->name,
                        body: $config['body'] ?? 'Workflow notification executed.',
                        type: 'workflow',
                        severity: 'info',
                    );
                }
                $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'send_notification', 'status' => $dryRun ? 'dry_run_ok' : 'sent'];
            } elseif ($type === 'create_task') {
                if (! $dryRun && $actor->default_company_id) {
                    $project = Project::query()->withoutGlobalScopes()->where('company_id', $actor->default_company_id)->first();
                    if ($project) {
                        ProjectTask::query()->create([
                            'tenant_id' => $workflow->tenant_id,
                            'company_id' => $actor->default_company_id,
                            'project_id' => $project->id,
                            'title' => $config['title'] ?? 'Automated Workflow Task',
                            'stage' => 'todo',
                            'priority' => 'medium',
                            'assignee_user_id' => $actor->id,
                        ]);
                    }
                }
                $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'create_task', 'status' => $dryRun ? 'dry_run_ok' : 'created'];
            } elseif ($type === 'http_webhook') {
                $targetUrl = (string) ($config['url'] ?? '');
                if ($targetUrl === '' || ! DomainEventDispatcher::isSafeUrl($targetUrl)) {
                    $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'http_webhook', 'status' => 'blocked_unsafe_url'];
                } elseif ($dryRun) {
                    $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'http_webhook', 'status' => 'dry_run_ok', 'url' => $targetUrl];
                } else {
                    try {
                        $resp = Http::timeout(4)->post($targetUrl, ['workflow' => $workflow->name, 'payload' => $payload]);
                        $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'http_webhook', 'status' => $resp->successful() ? 'delivered' : 'http_error', 'status_code' => $resp->status()];
                    } catch (\Throwable $e) {
                        $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => 'http_webhook', 'status' => 'failed', 'error' => $e->getMessage()];
                    }
                }
            } else {
                $logs[] = ['node_id' => $node['id'] ?? $stepCount, 'type' => $type, 'status' => 'executed'];
            }
        }

        return WorkflowExecution::query()->create([
            'tenant_id' => $workflow->tenant_id,
            'workflow_id' => $workflow->id,
            'idempotency_key' => $idempotencyKey,
            'is_dry_run' => $dryRun,
            'status' => 'completed',
            'trigger_payload' => $payload,
            'step_logs' => $logs,
        ]);
    }

    private function evaluateCondition(array $config, array $payload): bool
    {
        if (isset($config['rules']) && is_array($config['rules']) && count($config['rules']) > 0) {
            $logic = strtolower((string) ($config['logic'] ?? 'and'));
            foreach ($config['rules'] as $rule) {
                $ok = $this->evaluateSingleCondition((array) $rule, $payload);
                if ($logic === 'or' && $ok) {
                    return true;
                }
                if ($logic !== 'or' && ! $ok) {
                    return false;
                }
            }

            return $logic !== 'or';
        }

        return $this->evaluateSingleCondition($config, $payload);
    }

    private function evaluateSingleCondition(array $config, array $payload): bool
    {
        $field = $config['field'] ?? null;
        if ($field === null || $field === '') {
            return true;
        }

        $actual = $payload[$field] ?? null;
        $operator = strtolower((string) ($config['operator'] ?? 'eq'));
        $expected = $config['value'] ?? ($config['equals'] ?? null);

        return match ($operator) {
            'neq', '!=' => $actual != $expected,
            'gt', '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'gte', '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'lt', '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'lte', '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'contains' => is_string($actual) && is_string($expected) && str_contains(mb_strtolower($actual), mb_strtolower($expected)),
            default => $actual === $expected || (string) $actual === (string) $expected,
        };
    }
}
