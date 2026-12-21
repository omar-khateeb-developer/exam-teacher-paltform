<?php

namespace Database\Seeders;

use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DefaultErrorRulesSeeder extends Seeder
{
    public function run(): void
    {
        app(TenantContext::class)->runAsSystem(function (): void {
            $rules = [
                [
                    'code' => 'SVA_3RD_SING_BASE',
                    'name' => 'Subject-Verb Agreement (3rd Person Singular)',
                    'description' => 'Detects singular 3rd-person pronouns followed by bare plural verb forms like go/do/have.',
                    'grammar_topic' => 'Subject-Verb Agreement',
                    'detection_logic_json' => ['regex' => '/\b(he|she|it)\s+(go|do|have|eat|play|work)\b/i', 'confidence' => 0.90],
                    'positive_examples_json' => ['She goes to school.', 'He has a book.'],
                    'negative_examples_json' => ['She go to school.', 'He have a book.'],
                    'explanation' => 'Third-person singular subjects (he/she/it) require -s/-es or "has"/"does" in the present simple.',
                    'correct_form_template' => 'Add -s / -es or use has/does with he/she/it',
                    'min_confidence' => 0.80,
                ],
                [
                    'code' => 'PAST_DID_WITH_PAST_VERB',
                    'name' => 'Did + Past Tense Verb Error',
                    'description' => 'Detects auxiliary did/didn\'t paired with an irregular past verb instead of base verb.',
                    'grammar_topic' => 'Verb Tenses',
                    'detection_logic_json' => ['regex' => '/\b(did|didn\'t|did not)\s+(went|ate|saw|came|took|wrote|made)\b/i', 'confidence' => 0.92],
                    'positive_examples_json' => ['Did you go?', 'She did not see it.'],
                    'negative_examples_json' => ['Did you went?', 'She did not saw it.'],
                    'explanation' => 'After "did" or "did not", always use the base (infinitive) form of the verb.',
                    'correct_form_template' => 'did + base verb (e.g., did go)',
                    'min_confidence' => 0.85,
                ],
                [
                    'code' => 'ARTICLE_A_BEFORE_VOWEL',
                    'name' => 'Indefinite Article "a" Before Vowel Sound',
                    'description' => 'Detects "a" directly before common vowel-initial nouns.',
                    'grammar_topic' => 'Articles',
                    'detection_logic_json' => ['regex' => '/\ba\s+(apple|orange|umbrella|elephant|egg|hour|idea)\b/i', 'confidence' => 0.88],
                    'positive_examples_json' => ['an apple', 'an umbrella'],
                    'negative_examples_json' => ['a apple', 'a umbrella'],
                    'explanation' => 'Use "an" instead of "a" before words beginning with a vowel sound.',
                    'correct_form_template' => 'an + vowel-sound noun',
                    'min_confidence' => 0.75,
                ],
            ];

            foreach ($rules as $rule) {
                $existing = ErrorRule::query()->withoutGlobalScopes()
                    ->whereNull('organization_id')
                    ->where('code', $rule['code'])
                    ->where('rule_version', 1)
                    ->first();

                if (! $existing) {
                    ErrorRule::query()->withoutGlobalScopes()->create([
                        'organization_id' => null,
                        'rule_version' => 1,
                        'is_active' => true,
                        ...$rule,
                    ]);
                }
            }
        });
    }
}
