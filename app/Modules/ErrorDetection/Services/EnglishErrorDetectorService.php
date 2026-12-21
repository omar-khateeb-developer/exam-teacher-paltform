<?php

namespace App\Modules\ErrorDetection\Services;

use App\Modules\ErrorDetection\Models\DetectedError;
use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Modules\Grading\Models\GradingResult;

class EnglishErrorDetectorService
{
    /**
     * Evaluate text against active error rules and return structured diagnostic hits (no DB writes).
     *
     * @return array<int, array<string, mixed>>
     */
    public function analyzeText(string $text, ?int $organizationId = null): array
    {
        if (trim($text) === '') {
            return [];
        }

        $rules = ErrorRule::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('organization_id')->when($organizationId, fn ($q2) => $q2->orWhere('organization_id', $organizationId)))
            ->get();

        $hits = [];
        foreach ($rules as $rule) {
            $logic = $rule->detection_logic_json ?? [];
            $pattern = $logic['regex'] ?? null;
            $confidence = (float) ($logic['confidence'] ?? 0.85);

            if (! is_string($pattern) || $pattern === '') {
                continue;
            }

            if (@preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                $tier = $this->resolveCertaintyTier($confidence);
                $hits[] = [
                    'error_rule_id' => $rule->id,
                    'rule_code' => $rule->code,
                    'grammar_topic' => $rule->grammar_topic,
                    'certainty_tier' => $tier,
                    'confidence' => $confidence,
                    'evidence_span' => [
                        'matched_text' => $match[0][0],
                        'offset' => $match[0][1],
                        'correct_form_template' => $rule->correct_form_template,
                    ],
                    'explanation' => $rule->explanation,
                ];
            }
        }

        return $hits;
    }

    public function recordForGradingResult(GradingResult $gradingResult, int $studentProfileId, string $text): void
    {
        $hits = $this->analyzeText($text, $gradingResult->organization_id);

        foreach ($hits as $hit) {
            DetectedError::query()->create([
                'organization_id' => $gradingResult->organization_id,
                'grading_result_id' => $gradingResult->id,
                'student_profile_id' => $studentProfileId,
                'error_rule_id' => $hit['error_rule_id'],
                'certainty_tier' => $hit['certainty_tier'],
                'confidence' => $hit['confidence'],
                'evidence_span_json' => $hit['evidence_span'],
                'explanation' => $hit['explanation'],
                'created_at' => now(),
            ]);
        }
    }

    public function testSingleRule(ErrorRule $rule, string $sampleText): array
    {
        $pattern = $rule->detection_logic_json['regex'] ?? '';
        $confidence = (float) ($rule->detection_logic_json['confidence'] ?? 0.85);

        if ($pattern === '' || @preg_match($pattern, $sampleText, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return ['matched' => false, 'certainty_tier' => null, 'evidence' => null];
        }

        return [
            'matched' => true,
            'certainty_tier' => $this->resolveCertaintyTier($confidence),
            'confidence' => $confidence,
            'evidence' => ['matched_text' => $match[0][0], 'offset' => $match[0][1]],
            'explanation' => $rule->explanation,
        ];
    }

    private function resolveCertaintyTier(float $confidence): string
    {
        return match (true) {
            $confidence >= 0.85 => 'confirmed',
            $confidence >= 0.70 => 'probable',
            $confidence >= 0.50 => 'potential',
            default => 'unclassified',
        };
    }
}
