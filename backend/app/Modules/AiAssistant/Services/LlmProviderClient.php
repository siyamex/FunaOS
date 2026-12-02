<?php

namespace App\Modules\AiAssistant\Services;

use App\Modules\AiAssistant\Models\AiProviderConfig;
use Illuminate\Support\Facades\Http;

/**
 * Provider-independent HTTP LLM client supporting OpenAI, Gemini, Anthropic,
 * and OpenAI-compatible self-hosted inference endpoints.
 */
final class LlmProviderClient
{
    public function complete(AiProviderConfig $config, string $systemPrompt, string $userPrompt): ?string
    {
        $apiKey = $config->api_key_encrypted;
        if (empty($apiKey) && $config->provider !== 'openai_compatible') {
            return null;
        }

        try {
            return match ($config->provider) {
                'openai', 'openai_compatible' => $this->callOpenAiCompatible($config, $apiKey, $systemPrompt, $userPrompt),
                'gemini' => $this->callGemini($config, (string) $apiKey, $systemPrompt, $userPrompt),
                'anthropic' => $this->callAnthropic($config, (string) $apiKey, $systemPrompt, $userPrompt),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }

    private function callOpenAiCompatible(AiProviderConfig $config, ?string $apiKey, string $system, string $user): ?string
    {
        $url = $config->endpoint_url ?: 'https://api.openai.com/v1/chat/completions';
        $headers = $apiKey ? ['Authorization' => "Bearer {$apiKey}"] : [];

        $res = Http::withHeaders($headers)
            ->timeout(15)
            ->post($url, [
                'model' => $config->model_name,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
                'temperature' => 0.1,
            ]);

        return $res->successful() ? $res->json('choices.0.message.content') : null;
    }

    private function callGemini(AiProviderConfig $config, string $apiKey, string $system, string $user): ?string
    {
        $url = $config->endpoint_url
            ?: "https://generativelanguage.googleapis.com/v1beta/models/{$config->model_name}:generateContent?key={$apiKey}";

        $res = Http::timeout(15)->post($url, [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['parts' => [['text' => $user]]]],
        ]);

        return $res->successful() ? $res->json('candidates.0.content.parts.0.text') : null;
    }

    private function callAnthropic(AiProviderConfig $config, string $apiKey, string $system, string $user): ?string
    {
        $url = $config->endpoint_url ?: 'https://api.anthropic.com/v1/messages';

        $res = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout(15)->post($url, [
            'model' => $config->model_name,
            'max_tokens' => 1024,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
        ]);

        return $res->successful() ? $res->json('content.0.text') : null;
    }
}
