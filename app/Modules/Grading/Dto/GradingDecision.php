<?php

namespace App\Modules\Grading\Dto;

class GradingDecision
{
    /**
     * @param  array<string, mixed>  $normalizedAnswer
     * @param  array<int|string, mixed>  $appliedRules
     */
    public function __construct(
        public readonly array $normalizedAnswer,
        public readonly float $autoScore,
        public readonly float $maxScore,
        public readonly string $correctnessStatus, // correct|partial|incorrect|uncertain
        public readonly string $gradingMethod, // deterministic|local_algo|local_model|external_ai|manual
        public readonly ?float $confidence,
        public readonly array $appliedRules,
        public readonly ?string $explanation,
        public readonly string $reviewStatus = 'auto_accepted', // auto_accepted|pending_review
    ) {}
}
