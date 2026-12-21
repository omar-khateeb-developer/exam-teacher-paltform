<?php

namespace App\Modules\AiGovernance\Services;

use App\Modules\AiGovernance\Contracts\LocalModelGatewayInterface;
use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaLocalModelGateway implements LocalModelGatewayInterface
{
    public function isAvailable(): bool
    {
        return (bool) config('ai.local_enabled', false);
    }

    public function generate(string $operationType, string $prompt): array
    {
        $model = (string) config('ai.ollama_model', 'llama3.2:3b');
        if (! $this->isAvailable()) {
            return ['ok' => false, 'output' => null, 'model' => $model, 'input_tokens' => 0, 'output_tokens' => 0];
        }

        try {
            $res = Http::timeout(15)->post(rtrim((string) config('ai.ollama_url'), '/').'/api/generate', [
                'model' => $model,
                'prompt' => $prompt,
                'stream' => false,
            ]);

            if (! $res->successful()) {
                return ['ok' => false, 'output' => null, 'model' => $model, 'input_tokens' => 0, 'output_tokens' => 0];
            }

            $body = $res->json();

            return [
                'ok' => true,
                'output' => $body['response'] ?? null,
                'model' => $model,
                'input_tokens' => (int) ($body['prompt_eval_count'] ?? 0),
                'output_tokens' => (int) ($body['eval_count'] ?? 0),
            ];
        } catch (Throwable) {
            return ['ok' => false, 'output' => null, 'model' => $model, 'input_tokens' => 0, 'output_tokens' => 0];
        }
    }
}
