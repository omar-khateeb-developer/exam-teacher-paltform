<?php

use App\Http\Middleware\ResolveTenantContext;
use App\Modules\Academics\Controllers\ClassController;
use App\Modules\ActivityTracking\Controllers\ActivityTrackingController;
use App\Modules\ActivityTracking\Controllers\LiveMonitorController;
use App\Modules\AiGovernance\Controllers\AiGovernanceController;
use App\Modules\Analytics\Controllers\AnalyticsController;
use App\Modules\Audit\Controllers\AuditLogController;
use App\Modules\Billing\Controllers\BillingController;
use App\Modules\Content\Controllers\ContentItemController;
use App\Modules\Content\Controllers\TopicController;
use App\Modules\ErrorDetection\Controllers\ErrorRuleController;
use App\Modules\ExamDelivery\Controllers\ExamAttemptController;
use App\Modules\Examinations\Controllers\ExaminationController;
use App\Modules\Grading\Controllers\GradingController;
use App\Modules\IdentityAuth\Controllers\AuthController;
use App\Modules\LearningObjectives\Controllers\LearningObjectiveController;
use App\Modules\Mastery\Controllers\MasteryController;
use App\Modules\Memberships\Controllers\MembershipController;
use App\Modules\Memberships\Controllers\RoleController;
use App\Modules\Notifications\Controllers\NotificationController;
use App\Modules\Organizations\Controllers\BranchController;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\People\Controllers\StudentController;
use App\Modules\People\Controllers\TeacherController;
use App\Modules\QuestionBank\Controllers\QuestionBankController;
use App\Modules\QuestionBank\Controllers\QuestionController;
use App\Modules\Remedial\Controllers\RemedialController;
use App\Modules\Reporting\Controllers\ReportController;
use App\Modules\Sources\Controllers\SourceController;
use App\Modules\Subjects\Controllers\SubjectController;
use App\Modules\SystemAdmin\Controllers\SystemAdminController;
use App\Modules\Taxonomy\Controllers\TaxonomyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/preferences', [AuthController::class, 'updatePreferences']);
        Route::post('/context/organization', [AuthController::class, 'switchOrganization']);
        Route::post('/organizations', [OrganizationController::class, 'store']);
        Route::get('/billing/plans', [BillingController::class, 'plans']);

        Route::prefix('admin')->group(function () {
            Route::get('/organizations', [SystemAdminController::class, 'organizations']);
            Route::patch('/organizations/{organizationId}/status', [SystemAdminController::class, 'updateOrganizationStatus']);
        });

        Route::middleware(ResolveTenantContext::class)->group(function () {
            Route::get('/organizations/current', [OrganizationController::class, 'showCurrent']);
            Route::patch('/organizations/current', [OrganizationController::class, 'updateCurrent']);

            Route::apiResource('branches', BranchController::class);

            Route::get('/memberships', [MembershipController::class, 'index']);
            Route::post('/memberships', [MembershipController::class, 'store']);
            Route::patch('/memberships/{membershipId}', [MembershipController::class, 'update']);

            Route::get('/roles', [RoleController::class, 'index']);
            Route::post('/roles', [RoleController::class, 'store']);

            Route::apiResource('students', StudentController::class)->except(['destroy']);
            Route::apiResource('teachers', TeacherController::class)->only(['index', 'store', 'show']);

            Route::apiResource('classes', ClassController::class);
            Route::post('/classes/{classId}/teachers', [ClassController::class, 'assignTeacher']);
            Route::post('/classes/{classId}/enrollments', [ClassController::class, 'enrollStudent']);
            Route::delete('/classes/{classId}/enrollments/{studentProfileId}', [ClassController::class, 'withdrawStudent']);

            Route::get('/taxonomy/levels', [TaxonomyController::class, 'levels']);
            Route::get('/subjects', [SubjectController::class, 'index']);
            Route::post('/subjects', [SubjectController::class, 'store']);
            Route::patch('/subjects/{subjectId}', [SubjectController::class, 'update']);

            Route::get('/topics', [TopicController::class, 'index']);
            Route::post('/topics', [TopicController::class, 'store']);
            Route::patch('/topics/{topicId}', [TopicController::class, 'update']);

            Route::get('/learning-objectives', [LearningObjectiveController::class, 'index']);
            Route::post('/learning-objectives', [LearningObjectiveController::class, 'store']);
            Route::patch('/learning-objectives/{objectiveId}', [LearningObjectiveController::class, 'update']);

            Route::apiResource('sources', SourceController::class)->except(['update']);
            Route::post('/sources/{sourceId}/reprocess', [SourceController::class, 'reprocess']);
            Route::patch('/sources/{sourceId}/chunks/{chunkId}/review', [SourceController::class, 'reviewChunk']);

            Route::apiResource('content-items', ContentItemController::class);

            Route::get('/question-banks', [QuestionBankController::class, 'index']);
            Route::post('/question-banks', [QuestionBankController::class, 'store']);
            Route::apiResource('questions', QuestionController::class)->except(['destroy']);
            Route::post('/questions/{questionId}/status', [QuestionController::class, 'transitionStatus']);
            Route::post('/questions/generate-local', [QuestionController::class, 'generateLocal']);

            Route::get('/examinations', [ExaminationController::class, 'index']);
            Route::post('/examinations', [ExaminationController::class, 'store']);
            Route::get('/examinations/{examId}', [ExaminationController::class, 'show']);
            Route::post('/examinations/{examId}/publish', [ExaminationController::class, 'publish']);
            Route::post('/examinations/{examId}/attempts/start', [ExamAttemptController::class, 'start']);

            Route::post('/attempts/{attemptId}/answers', [ExamAttemptController::class, 'saveAnswer']);
            Route::post('/attempts/{attemptId}/submit', [ExamAttemptController::class, 'submit']);
            Route::get('/attempts/{attemptId}/offline-bundle', [ExamAttemptController::class, 'offlineBundle']);
            Route::post('/attempts/{attemptId}/offline-sync', [ExamAttemptController::class, 'syncOffline']);
            Route::get('/attempts/{attemptId}/adaptive-next', [ExamAttemptController::class, 'nextAdaptive']);
            Route::post('/attempts/{attemptId}/events/batch', [ActivityTrackingController::class, 'ingestBatch']);

            Route::get('/monitor/examinations/{examId}', [LiveMonitorController::class, 'examDashboard']);
            Route::get('/monitor/examinations/{examId}/attempts/{attemptId}', [LiveMonitorController::class, 'attemptTimeline']);

            Route::get('/grading/pending', [GradingController::class, 'pendingReviews']);
            Route::post('/grading/results/{gradingResultId}/review', [GradingController::class, 'review']);

            Route::get('/error-rules', [ErrorRuleController::class, 'index']);
            Route::post('/error-rules', [ErrorRuleController::class, 'store']);
            Route::patch('/error-rules/{ruleId}', [ErrorRuleController::class, 'update']);
            Route::post('/error-rules/{ruleId}/test', [ErrorRuleController::class, 'testRule']);

            Route::get('/mastery/students/{studentProfileId}', [MasteryController::class, 'timeline']);
            Route::post('/remedial/templates', [RemedialController::class, 'storeTemplate']);
            Route::post('/remedial/assign', [RemedialController::class, 'assign']);
            Route::post('/remedial/{assignmentId}/complete', [RemedialController::class, 'complete']);

            Route::get('/analytics/students/{studentProfileId}', [AnalyticsController::class, 'student']);
            Route::get('/analytics/classes/{classId}', [AnalyticsController::class, 'classroom']);
            Route::get('/analytics/questions/{questionId}', [AnalyticsController::class, 'question']);

            Route::get('/ai-policy', [AiGovernanceController::class, 'showPolicy']);
            Route::put('/ai-policy', [AiGovernanceController::class, 'upsertPolicy']);
            Route::get('/ai-usage-logs', [AiGovernanceController::class, 'usageLogs']);

            Route::get('/billing/subscription', [BillingController::class, 'currentSubscription']);
            Route::post('/billing/subscribe', [BillingController::class, 'subscribe']);
            Route::post('/billing/invoices', [BillingController::class, 'issueInvoice']);
            Route::post('/billing/subscriptions/{subscriptionId}/cancel', [BillingController::class, 'cancel']);

            Route::post('/reports/students/{studentProfileId}/export', [ReportController::class, 'exportStudent']);
            Route::get('/reports/exports/{exportId}/download', [ReportController::class, 'download']);

            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/{notificationId}/read', [NotificationController::class, 'markRead']);

            Route::get('/audit-logs', [AuditLogController::class, 'index']);
        });
    });
});
