# AI GOVERNANCE SPECIFICATION

1. **Default State:** `AI_EXTERNAL_ENABLED=false` and `AI_LOCAL_ENABLED=false` (`config/ai.php`). The platform operates fully without any external AI provider.
2. **Centralized Gateway:** All AI requests must route through `App\Modules\AiGovernance\Services\AiOrchestrator`. Direct provider HTTP calls from controllers, models, or frontend components are forbidden.
3. **Enforcement Order:**
   - Global config flag → Organization `ai_organization_policies` → Allowed operations list → Monthly budget (`monthly_budget_cents`) → Unexpired `ai_credit_grants` → `PiiScrubber` → Provider call → `ai_usage_logs` + `audit_logs`.
4. **Local Open-Source Model Requirements (Ollama / llama.cpp — Optional):**
   - Verified CPU/RAM baseline before enabling: minimum 8 GB RAM (CPU-only 3B quantized models like `llama3.2:3b`, ~2.5 GB disk) or 16 GB+ RAM / GPU for 7B+ models.
   - Never download weights automatically; inspect server capacity and license (Apache-2.0 / Llama Community License) before enabling `AI_LOCAL_ENABLED=true`.
5. **Fallback Policy:** Any disabled flag, exceeded quota, or provider outage safely degrades to `requires_human_review = true` without blocking exams or grading.
