<?php

namespace App\Providers;

use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Policies\SchoolClassPolicy;
use App\Modules\AdaptiveTesting\Contracts\AdaptiveSelectorInterface;
use App\Modules\AdaptiveTesting\Services\RuleBasedAdaptiveSelector;
use App\Modules\AiGovernance\Contracts\ExternalAiProviderInterface;
use App\Modules\AiGovernance\Contracts\LocalModelGatewayInterface;
use App\Modules\AiGovernance\Services\NullExternalAiProvider;
use App\Modules\AiGovernance\Services\OllamaLocalModelGateway;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Policies\AuditLogPolicy;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\Topic;
use App\Modules\Content\Policies\ContentItemPolicy;
use App\Modules\Content\Policies\TopicPolicy;
use App\Modules\DocumentProcessing\Contracts\UrlContentFetcherInterface;
use App\Modules\DocumentProcessing\Extractors\SafeHttpUrlContentFetcher;
use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Modules\ErrorDetection\Policies\ErrorRulePolicy;
use App\Modules\ExamDelivery\Events\AttemptSubmitted;
use App\Modules\Examinations\Models\Examination;
use App\Modules\Examinations\Policies\ExaminationPolicy;
use App\Modules\Grading\Events\AttemptGraded;
use App\Modules\Grading\Listeners\GradeSubmittedAttemptListener;
use App\Modules\Grading\Models\GradingResult;
use App\Modules\Grading\Policies\GradingResultPolicy;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\LearningObjectives\Policies\LearningObjectivePolicy;
use App\Modules\Mastery\Listeners\UpdateMasteryOnAttemptGradedListener;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Models\Role;
use App\Modules\Memberships\Policies\MembershipPolicy;
use App\Modules\Memberships\Policies\RolePolicy;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationBranch;
use App\Modules\Organizations\Policies\OrganizationBranchPolicy;
use App\Modules\Organizations\Policies\OrganizationPolicy;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\People\Policies\StudentProfilePolicy;
use App\Modules\People\Policies\TeacherProfilePolicy;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Policies\QuestionBankPolicy;
use App\Modules\QuestionBank\Policies\QuestionPolicy;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Sources\Policies\EducationalSourcePolicy;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Subjects\Policies\SubjectPolicy;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext);
        $this->app->bind(UrlContentFetcherInterface::class, SafeHttpUrlContentFetcher::class);
        $this->app->bind(AdaptiveSelectorInterface::class, RuleBasedAdaptiveSelector::class);
        $this->app->bind(LocalModelGatewayInterface::class, OllamaLocalModelGateway::class);
        $this->app->bind(ExternalAiProviderInterface::class, NullExternalAiProvider::class);
    }

    public function boot(): void
    {
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(OrganizationBranch::class, OrganizationBranchPolicy::class);
        Gate::policy(OrganizationMembership::class, MembershipPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(SchoolClass::class, SchoolClassPolicy::class);
        Gate::policy(StudentProfile::class, StudentProfilePolicy::class);
        Gate::policy(TeacherProfile::class, TeacherProfilePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(Topic::class, TopicPolicy::class);
        Gate::policy(LearningObjective::class, LearningObjectivePolicy::class);
        Gate::policy(EducationalSource::class, EducationalSourcePolicy::class);
        Gate::policy(ContentItem::class, ContentItemPolicy::class);
        Gate::policy(QuestionBank::class, QuestionBankPolicy::class);
        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(Examination::class, ExaminationPolicy::class);
        Gate::policy(GradingResult::class, GradingResultPolicy::class);
        Gate::policy(ErrorRule::class, ErrorRulePolicy::class);

        Event::listen(AttemptSubmitted::class, GradeSubmittedAttemptListener::class);
        Event::listen(AttemptGraded::class, UpdateMasteryOnAttemptGradedListener::class);

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
