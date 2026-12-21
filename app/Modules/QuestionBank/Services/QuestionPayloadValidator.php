<?php

namespace App\Modules\QuestionBank\Services;

use Illuminate\Validation\ValidationException;

class QuestionPayloadValidator
{
    public function validate(string $type, array $prompt, ?array $options, array $answerKey, ?array $mediaPaths = null): void
    {
        if (empty($prompt['text']) && empty($prompt['speaking_prompt']) && empty($prompt['incorrect_sentence'])) {
            throw ValidationException::withMessages(['prompt' => [__('Question prompt text is required.')]]);
        }

        match ($type) {
            'mcq' => $this->validateMcq($options, $answerKey),
            'true_false' => $this->validateTrueFalse($answerKey),
            'fill_blank' => $this->validateFillBlank($answerKey),
            'sentence_correction' => $this->validateSentenceCorrection($prompt, $answerKey),
            'matching' => $this->validateMatching($options, $answerKey),
            'ordering' => $this->validateOrdering($options, $answerKey),
            'short_answer' => $this->validateShortAnswer($answerKey),
            'long_answer', 'essay' => $this->validateRubric($answerKey),
            'listening' => $this->validateListening($prompt, $answerKey, $mediaPaths),
            'speaking' => $this->validateSpeaking($prompt, $answerKey),
            'image_based' => $this->validateImageBased($prompt, $answerKey, $mediaPaths),
            default => throw ValidationException::withMessages(['question_type' => [__('Unsupported question type.')]]),
        };
    }

    private function validateMcq(?array $options, array $answerKey): void
    {
        $items = $options['items'] ?? $options ?? [];
        if (! is_array($items) || count($items) < 2) {
            throw ValidationException::withMessages(['options' => [__('MCQ requires at least 2 options.')]]);
        }

        $optionIds = collect($items)->pluck('id')->filter()->values()->all();
        $correct = $answerKey['correct_option_ids'] ?? [];
        if (! is_array($correct) || count($correct) < 1 || array_diff($correct, $optionIds) !== []) {
            throw ValidationException::withMessages(['answer_key' => [__('MCQ answer_key requires valid correct_option_ids.')]]);
        }
    }

    private function validateTrueFalse(array $answerKey): void
    {
        if (! array_key_exists('correct_boolean', $answerKey) || ! is_bool($answerKey['correct_boolean'])) {
            throw ValidationException::withMessages(['answer_key' => [__('True/False requires boolean correct_boolean.')]]);
        }
    }

    private function validateFillBlank(array $answerKey): void
    {
        $blanks = $answerKey['blanks'] ?? [];
        if (! is_array($blanks) || count($blanks) < 1) {
            throw ValidationException::withMessages(['answer_key' => [__('Fill in the blanks requires at least 1 blank entry.')]]);
        }

        foreach ($blanks as $blank) {
            if (empty($blank['accepted_answers']) || ! is_array($blank['accepted_answers'])) {
                throw ValidationException::withMessages(['answer_key' => [__('Each blank requires accepted_answers.')]]);
            }
        }
    }

    private function validateSentenceCorrection(array $prompt, array $answerKey): void
    {
        if (empty($prompt['incorrect_sentence'])) {
            throw ValidationException::withMessages(['prompt' => [__('Sentence correction requires prompt.incorrect_sentence.')]]);
        }
        if (empty($answerKey['accepted_sentences']) || ! is_array($answerKey['accepted_sentences'])) {
            throw ValidationException::withMessages(['answer_key' => [__('Sentence correction requires accepted_sentences.')]]);
        }
    }

    private function validateMatching(?array $options, array $answerKey): void
    {
        $left = $options['left'] ?? [];
        $right = $options['right'] ?? [];
        $pairs = $answerKey['pairs'] ?? [];

        if (count($left) < 2 || count($right) < 2 || count($pairs) < 2) {
            throw ValidationException::withMessages(['options' => [__('Matching requires left, right, and pairs with at least 2 items.')]]);
        }
    }

    private function validateOrdering(?array $options, array $answerKey): void
    {
        $items = $options['items'] ?? [];
        $correctOrder = $answerKey['correct_order'] ?? [];

        if (count($items) < 2 || count($correctOrder) !== count($items)) {
            throw ValidationException::withMessages(['answer_key' => [__('Ordering requires correct_order matching all items.')]]);
        }
    }

    private function validateShortAnswer(array $answerKey): void
    {
        $hasAccepted = ! empty($answerKey['accepted_answers']) && is_array($answerKey['accepted_answers']);
        $hasKeywords = ! empty($answerKey['keywords']) && is_array($answerKey['keywords']);
        if (! $hasAccepted && ! $hasKeywords) {
            throw ValidationException::withMessages(['answer_key' => [__('Short answer requires accepted_answers or keywords.')]]);
        }
    }

    private function validateRubric(array $answerKey): void
    {
        if (empty($answerKey['rubric']) || ! is_array($answerKey['rubric'])) {
            throw ValidationException::withMessages(['answer_key' => [__('Long answer / essay requires a grading rubric.')]]);
        }
    }

    private function validateListening(array $prompt, array $answerKey, ?array $mediaPaths): void
    {
        if (empty($mediaPaths['audio_path']) && empty($prompt['audio_url'])) {
            throw ValidationException::withMessages(['media_paths' => [__('Listening question requires audio_path or prompt.audio_url.')]]);
        }
        if (empty($answerKey)) {
            throw ValidationException::withMessages(['answer_key' => [__('Listening question requires answer_key.')]]);
        }
    }

    private function validateSpeaking(array $prompt, array $answerKey): void
    {
        if (empty($prompt['speaking_prompt']) && empty($prompt['text'])) {
            throw ValidationException::withMessages(['prompt' => [__('Speaking question requires speaking_prompt or text.')]]);
        }
        if (empty($answerKey['rubric']) && empty($answerKey['target_transcript'])) {
            throw ValidationException::withMessages(['answer_key' => [__('Speaking question requires rubric or target_transcript.')]]);
        }
    }

    private function validateImageBased(array $prompt, array $answerKey, ?array $mediaPaths): void
    {
        if (empty($mediaPaths['image_path']) && empty($prompt['image_url'])) {
            throw ValidationException::withMessages(['media_paths' => [__('Image-based question requires image_path or prompt.image_url.')]]);
        }
        if (empty($answerKey)) {
            throw ValidationException::withMessages(['answer_key' => [__('Image-based question requires answer_key.')]]);
        }
    }
}
