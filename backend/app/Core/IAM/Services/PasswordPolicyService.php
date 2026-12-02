<?php

namespace App\Core\IAM\Services;

use App\Core\Settings\Services\SettingsService;
use App\Core\Shared\Exceptions\DomainException;

/**
 * Evaluates password strength rules against tenant-configured security policies.
 */
final class PasswordPolicyService
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * @return array{min_length: int, require_uppercase: bool, require_number: bool, require_special: bool}
     */
    public function policyForTenant(string $tenantId): array
    {
        $configured = $this->settings->getTenantSetting('security', 'password_policy', $tenantId);
        $raw = is_array($configured) ? $configured : [];

        return [
            'min_length' => max(8, (int) ($raw['min_length'] ?? 8)),
            'require_uppercase' => (bool) ($raw['require_uppercase'] ?? false),
            'require_number' => (bool) ($raw['require_number'] ?? false),
            'require_special' => (bool) ($raw['require_special'] ?? false),
        ];
    }

    public function assertValid(string $password, string $tenantId): void
    {
        $policy = $this->policyForTenant($tenantId);
        $violations = [];

        if (mb_strlen($password) < $policy['min_length']) {
            $violations[] = "Must be at least {$policy['min_length']} characters.";
        }
        if ($policy['require_uppercase'] && preg_match('/[A-Z]/', $password) !== 1) {
            $violations[] = 'Must contain at least one uppercase letter.';
        }
        if ($policy['require_number'] && preg_match('/[0-9]/', $password) !== 1) {
            $violations[] = 'Must contain at least one number.';
        }
        if ($policy['require_special'] && preg_match('/[^a-zA-Z0-9]/', $password) !== 1) {
            $violations[] = 'Must contain at least one special character.';
        }

        if ($violations !== []) {
            throw new DomainException(
                'Password does not satisfy tenant security policy: ' . implode(' ', $violations),
                'PASSWORD_POLICY_VIOLATION',
                422,
                ['violations' => $violations, 'policy' => $policy],
            );
        }
    }
}
