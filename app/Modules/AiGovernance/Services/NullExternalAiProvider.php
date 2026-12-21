<?php

namespace App\Modules\AiGovernance\Services;

use App\Modules\AiGovernance\Contracts\ExternalAiProviderInterface;

class NullExternalAiProvider implements ExternalAiProviderInterface
{
    public function providerName(): string
    {
        return 'none';
    }

    public function complete(string $operationType, string $anonymizedPrompt): array
    {
        return [
            'ok' => false,
            'output' => null,
            'model' => 'none',
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cost_cents' => 0,
        ];
    }
}
