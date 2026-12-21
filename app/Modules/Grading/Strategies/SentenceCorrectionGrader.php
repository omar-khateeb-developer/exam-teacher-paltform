<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;
use App\Modules\Grading\Services\TextNormalizer;

class SentenceCorrectionGrader implements GradingStrategyInterface
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    public function supports(string $questionType): bool
    {
        return $questionType === 'sentence_correction';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $rules = $questionSnapshot['grading_rules'] ?? ['case_sensitive' => false, 'trim_whitespace' => true, 'strip_punctuation' => false];
        $rawText = (string) ($answer->raw_answer_json['text'] ?? '');
        $norm = $this->normalizer->normalize($rawText, $rules);

        if ($norm === '') {
            return new GradingDecision(['text' => ''], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['empty_answer'], 'No answer provided.');
        }

        $accepted = array_map(
            fn ($s) => $this->normalizer->normalize((string) $s, $rules),
            $questionSnapshot['answer_key']['accepted_sentences'] ?? []
        );

        if (in_array($norm, $accepted, true)) {
            return new GradingDecision(['text' => $norm], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['accepted_sentence_match'], 'Matched accepted corrected sentence.');
        }

        $bestSim = 0.0;
        foreach ($accepted as $candidate) {
            $bestSim = max($bestSim, $this->normalizer->similarityRatio($norm, $candidate));
        }

        // Uncertain near-match (Part 10.3): never silently convert uncertain answer into incorrect or full marks
        if ($bestSim >= 0.72) {
            return new GradingDecision(
                ['text' => $norm],
                0.0,
                $maxScore,
                'uncertain',
                'local_algo',
                round($bestSim, 4),
                ['near_match_requires_review'],
                'Close textual similarity detected; flagged for teacher review.',
                'pending_review',
            );
        }

        return new GradingDecision(['text' => $norm], 0.0, $maxScore, 'incorrect', 'deterministic', 0.90, ['sentence_mismatch'], 'Sentence correction did not match accepted forms.');
    }
}
