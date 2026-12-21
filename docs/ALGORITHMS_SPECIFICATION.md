# ALGORITHMS SPECIFICATION

## 1. Bayesian Knowledge Tracing (`MasteryEstimationService`, `bkt_v1`)
- **Problem:** Estimate latent student mastery per `learning_objective_id` from binary/ratio graded observations.
- **Inputs:** Ordered `skill_observations` (`score_ratio >= 0.70` treated as mastery evidence), difficulty, reliability.
- **Parameters:** `P_INIT = 0.35`, `P_TRANSIT = 0.15`, `P_GUESS = 0.20`, `P_SLIP = 0.10`.
- **Rules & Limitations:** Updates posterior `P(L_t)` and applies learning transition `P(L_t) + (1 - P(L_t)) * P_TRANSIT`. Observations `< 2` remain `uncertain` so a single mistake never triggers automated weakness diagnosis.

## 2. Rule-Based Adaptive Selector (`RuleBasedAdaptiveSelector`, `rule_based_v1`)
- **Problem:** Select next optimal question without erratic difficulty swings.
- **Rules:** Starts at medium difficulty (`2.0..3.5`); steps up (`3.5..5.0`) ONLY after `>= 2` consecutive `correct` responses and down (`1.0..2.5`) ONLY after `>= 2` consecutive `incorrect` responses. Stops at `MAX_QUESTIONS_REACHED`, `TARGET_MASTERY_ACHIEVED`, or `POOL_EXHAUSTED`. Every step logs `adaptive_decisions`.

## 3. Text Similarity & Error Detection (`TextNormalizer`, `EnglishErrorDetectorService`)
- **Limitation (Part 9.3):** Levenshtein similarity (`>= 0.72`) is NEVER treated as proof of semantic correctness; near-matches are flagged `uncertain` (`pending_review`) for teacher review.
- **Error Certainty Tiers:** `confirmed` (`>= 0.85`), `probable` (`>= 0.70`), `potential` (`>= 0.50`), `unclassified` (`< 0.50`), each storing `evidence_span_json`.

## 4. Question Analytics Small-Sample Guard (`AnalyticsService`)
- **Rule (Part 17.3):** Questions with `sample_count < 10` mark `is_statistically_reliable = false` and `potentially_ambiguous = false` to avoid false defective labeling.
