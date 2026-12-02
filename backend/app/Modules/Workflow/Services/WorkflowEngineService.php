<?php

namespace App\Modules\Workflow\Services;

use App\Core\Notifications\Services\NotificationService;
use App\Core\Shared\Exceptions\DomainException;
use App\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Workflow\Models\Workflow;
use App\Modules\Workflow\Models\WorkflowExecution;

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
                $field = $config['field'] ?? null;
                $expected = $config['equals'] ?? null;
                $actual = $field ? ($payload[$field] ?? null) : null;
                $passed = $field === null || $actual === $expected;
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
}
