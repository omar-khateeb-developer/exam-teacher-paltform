<?php

namespace App\Modules\AiGovernance\Contracts;

interface ExternalAiProviderInterface
{
    public function providerName(): string;

    /**
     * @return array{ok: bool, output: ?string, model: string, input_tokens: int, output_tokens: int, cost_cents: int}
     */
    public function complete(string $operationType, string $anonymizedPrompt): array;
}
