<?php

namespace App\Modules\AiGovernance\Contracts;

interface LocalModelGatewayInterface
{
    public function isAvailable(): bool;

    /**
     * @return array{ok: bool, output: ?string, model: string, input_tokens: int, output_tokens: int}
     */
    public function generate(string $operationType, string $prompt): array;
}
