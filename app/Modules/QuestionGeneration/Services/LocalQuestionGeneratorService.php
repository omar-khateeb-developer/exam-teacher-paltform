<?php

namespace App\Modules\QuestionGeneration\Services;

use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Services\QuestionService;
use App\Modules\Sources\Models\DocumentChunk;
use Illuminate\Support\Collection;

class LocalQuestionGeneratorService
{
    public function __construct(private readonly QuestionService $questionService) {}

    /**
     * Generate deterministic draft question candidates from a processed DocumentChunk with full source traceability.
     *
     * @return Collection<int, \App\Modules\QuestionBank\Models\Question>
     */
    public function generateFromChunk(DocumentChunk $chunk, QuestionBank $bank, int $actorUserId, ?int $learningObjectiveId = null): Collection
    {
        $chunk->loadMissing('sourceDocument.source');
        $source = $chunk->sourceDocument->source;
        $concepts = $chunk->extracted_concepts_json ?? [];
        $vocabPairs = $concepts['vocabulary_pairs'] ?? [];

        $sourceRef = [
            'source_id' => $source->id,
            'source_document_id' => $chunk->source_document_id,
            'page_number' => $chunk->page_number,
            'section_label' => $chunk->section_heading,
            'excerpt' => mb_substr($chunk->content_text, 0, 240),
            'learning_objective_id' => $learningObjectiveId,
        ];

        $loIds = $learningObjectiveId ? [$learningObjectiveId] : [];
        $created = collect();

        // 1. Generate Matching or Fill-Blank from extracted vocabulary pairs
        if (count($vocabPairs) >= 2) {
            $pairs = array_slice($vocabPairs, 0, 4);
            $left = [];
            $right = [];
            $answerPairs = [];

            foreach ($pairs as $i => $pair) {
                $lId = 'L'.($i + 1);
                $rId = 'R'.($i + 1);
                $left[] = ['id' => $lId, 'text' => $pair['term']];
                $right[] = ['id' => $rId, 'text' => $pair['definition']];
                $answerPairs[] = ['left_id' => $lId, 'right_id' => $rId];
            }

            $created->push($this->questionService->create($bank->organization_id, $actorUserId, [
                'question_bank_id' => $bank->id,
                'question_type' => 'matching',
                'subject_id' => $source->subject_id,
                'topic_id' => $source->topic_id,
                'educational_level_id' => $source->educational_level_id,
                'grade_id' => $source->grade_id,
                'language' => $source->language,
                'creation_method' => 'local_algo',
                'prompt' => ['text' => 'Match each term with its correct definition from the lesson.'],
                'options' => ['left' => $left, 'right' => $right],
                'answer_key' => ['pairs' => $answerPairs],
                'learning_objective_ids' => $loIds,
                'source_refs' => [$sourceRef],
            ]));
        } elseif (count($vocabPairs) === 1) {
            $pair = $vocabPairs[0];
            $created->push($this->questionService->create($bank->organization_id, $actorUserId, [
                'question_bank_id' => $bank->id,
                'question_type' => 'fill_blank',
                'subject_id' => $source->subject_id,
                'topic_id' => $source->topic_id,
                'educational_level_id' => $source->educational_level_id,
                'grade_id' => $source->grade_id,
                'language' => $source->language,
                'creation_method' => 'local_algo',
                'prompt' => ['text' => "_____ : {$pair['definition']}"],
                'answer_key' => ['blanks' => [['blank_index' => 0, 'accepted_answers' => [$pair['term']]]]],
                'learning_objective_ids' => $loIds,
                'source_refs' => [$sourceRef],
            ]));
        }

        // 2. Generate Fill-Blank from a declarative sentence containing a key term
        $sentences = preg_split('/(?<=[.!])\s+/', trim($chunk->content_text)) ?: [];
        foreach ($sentences as $sentence) {
            if (mb_strlen($sentence) >= 25 && mb_strlen($sentence) <= 180) {
                $words = preg_split('/\s+/', trim($sentence)) ?: [];
                $candidate = collect($words)
                    ->map(fn ($w) => trim($w, ".,!?:;\"'()"))
                    ->first(fn ($w) => mb_strlen($w) >= 5 && preg_match('/^[A-Za-z]+$/', $w));

                if ($candidate) {
                    $blankPrompt = preg_replace('/\b'.preg_quote($candidate, '/').'\b/', '_____', $sentence, 1);
                    $created->push($this->questionService->create($bank->organization_id, $actorUserId, [
                        'question_bank_id' => $bank->id,
                        'question_type' => 'fill_blank',
                        'subject_id' => $source->subject_id,
                        'topic_id' => $source->topic_id,
                        'educational_level_id' => $source->educational_level_id,
                        'grade_id' => $source->grade_id,
                        'language' => $source->language,
                        'creation_method' => 'local_algo',
                        'prompt' => ['text' => "Complete the sentence: {$blankPrompt}"],
                        'answer_key' => ['blanks' => [['blank_index' => 0, 'accepted_answers' => [$candidate]]]],
                        'learning_objective_ids' => $loIds,
                        'source_refs' => [$sourceRef],
                    ]));
                    break;
                }
            }
        }

        return $created;
    }
}
