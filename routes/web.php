<?php

use App\Http\Controllers\AuditRequestController;
use App\Http\Controllers\Auth\GoogleController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\MetaCapiController;

use App\Models\Project;

use App\Models\Setting;

Route::get('/', function () {
    $clientProjects = Project::withoutDemo()
        ->where('is_show_on_home', true)
        ->select('id', 'name', 'client', 'client_logo', 'slug', 'category', 'status', 'article_title', 'growth_percentage')
        ->latest()
        ->get()
        ->unique('client')
        ->values();

    return Inertia\Inertia::render('welcome', [
        'clientProjects' => $clientProjects,
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin konsultasi strategi digital marketing'),
    ]);
})->name('home');

Route::get('/case-study/{slug}', function ($slug) {
    $project = Project::withoutDemo()
        ->where(fn ($query) => $query->where('slug', $slug)
            ->orWhere('id', is_numeric($slug) ? $slug : 0)
            ->orWhere('client', 'LIKE', '%' . str_replace('-', ' ', $slug) . '%'))
        ->first();

    if (!$project) {
        return redirect()->route('home');
    }

    return Inertia\Inertia::render('case-study', [
        'project' => $project,
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya tertarik dengan studi kasus ' . ($project->client ?? 'brand') . ' dan ingin berdiskusi lebih lanjut'),
    ]);
})->name('case-study.show');

Route::get('/activation', function () {
    return Inertia\Inertia::render('activation', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin konsultasi mengenai alur aktivasi kerjasama digital marketing'),
    ]);
})->name('activation');

Route::get('/how-we-work', function () {
    return Inertia\Inertia::render('how-we-work', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin konsultasi mengenai Skema Metode & Funnel Strategy digital marketing'),
    ]);
})->name('how-we-work');

Route::get('/support', function () {
    return Inertia\Inertia::render('support', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin konsultasi mengenai Penunjang Bisnis (Digital Creative & Sistem ERP)'),
    ]);
})->name('support');

Route::get('/our-story', function () {
    return Inertia\Inertia::render('our-story', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya tertarik dengan cerita & filosofi Genial dan ingin berdiskusi lebih lanjut'),
    ]);
})->name('our-story');

Route::get('/privacy-policy', function () {
    return Inertia\Inertia::render('privacy-policy', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin bertanya mengenai Kebijakan Privasi'),
    ]);
})->name('privacy-policy');

Route::get('/terms', function () {
    return Inertia\Inertia::render('terms', [
        'whatsappNumber' => Setting::get('whatsapp_number', '6281234567890'),
        'whatsappDefaultMessage' => Setting::get('whatsapp_default_message', 'Halo Genial Digital Solution, saya ingin bertanya mengenai Syarat & Ketentuan'),
    ]);
})->name('terms');

// Generic OAuth redirect target for ad platform apps (Meta, Google, TikTok, LinkedIn).
// Only shows the result for now; token exchange is added per platform integration.
Route::get('/oauth/callback', function (Illuminate\Http\Request $request) {
    $error = is_string($request->query('error')) ? $request->query('error') : null;
    $errorDescription = is_string($request->query('error_description')) ? $request->query('error_description') : null;
    $hasCode = is_string($request->query('code')) && $request->query('code') !== '';

    return Inertia\Inertia::render('oauth-callback', [
        'status' => $error ? 'error' : ($hasCode ? 'success' : 'empty'),
        'errorMessage' => $error ? Illuminate\Support\Str::limit($errorDescription ?: $error, 200) : null,
    ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
})->name('oauth.callback');

Route::post('/audit-request', [AuditRequestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('audit.request');

Route::post('/api/meta-capi/track', [MetaCapiController::class, 'track'])
    ->middleware('throttle:20,1')
    ->name('meta.capi.track');

// Google OAuth Login Routes
Route::get('/auth/google', [GoogleController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// Shopee Open Platform Push (webhook). Authenticated by HMAC signature, not by session.
Route::post('/webhooks/shopee', \App\Http\Controllers\ShopeeWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.shopee');

// Single Redirect URL registered in the Shopee console. Staff (logged in) and shop owners using a
// client link both return here; the project is resolved from the server-side OAuth state.
Route::get('/auth/shopee/callback', [\App\Http\Controllers\ProjectFlow\ProjectShopeeController::class, 'oauthCallback'])
    ->middleware('throttle:60,1')
    ->name('auth.shopee.callback');

// Public pages for a shop owner who received a connect link. No account needed; the link is single-use.
Route::middleware('throttle:30,1')->prefix('hubungkan')->name('shopee.connect.')->group(function () {
    Route::get('/berhasil', [\App\Http\Controllers\ShopeeClientConnectController::class, 'done'])->name('done');
    Route::get('/{token}', [\App\Http\Controllers\ShopeeClientConnectController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('show');
    Route::get('/{token}/mulai', [\App\Http\Controllers\ShopeeClientConnectController::class, 'start'])->where('token', '[A-Za-z0-9]{48}')->name('start');
});

use App\Http\Controllers\ClaudeOfficeAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProjectFlow\ProjectDashboardController;
use App\Http\Controllers\ProjectFlow\ProjectBoardController;
use App\Http\Controllers\ProjectFlow\ProjectTimelineController;
use App\Http\Controllers\ProjectFlow\ProjectTeamController;
use App\Http\Controllers\ProjectFlow\ProjectReportController;
use App\Http\Controllers\ProjectFlow\ProjectCredentialController;
use App\Http\Controllers\ProjectFlow\ProjectMetaController;
use App\Http\Controllers\ProjectFlow\ProjectShopeeController;
use App\Http\Controllers\FinanceFlow\FinanceDashboardController;
use App\Http\Controllers\FinanceFlow\IncomeController;
use App\Http\Controllers\FinanceFlow\ExpenseController;
use App\Http\Controllers\FinanceFlow\AllocationController;
use App\Http\Controllers\FinanceFlow\FinancialReportController;
use App\Http\Controllers\FinanceFlow\FinanceSettingController;

use App\Http\Controllers\AgentPortalController;
use App\Http\Controllers\FinanceFlow\AgentController;
use App\Http\Controllers\FreelancerController;
use App\Http\Controllers\FreelancerPortalController;
use App\Http\Controllers\CreativeServiceController;

Route::get('/agent/portal/{access_token}', [AgentPortalController::class, 'index'])->name('agent.portal');

// Public Freelancer Portal (Magic Access Token)
Route::prefix('freelancer')->name('freelancer.portal.')->group(function () {
    Route::get('/portal/{access_token}', [FreelancerPortalController::class, 'index'])->name('show');
    Route::post('/portal/{access_token}/tasks/{assignment}/submit', [FreelancerPortalController::class, 'submitWork'])->name('submit');
    Route::put('/portal/{access_token}/tasks/{assignment}/status', [FreelancerPortalController::class, 'updateStatus'])->name('updateStatus');
    Route::post('/portal/{access_token}/contents/{contentPlan}/submit', [FreelancerPortalController::class, 'submitContentWork'])->name('submitContent');
    Route::put('/portal/{access_token}/contents/{contentPlan}/status', [FreelancerPortalController::class, 'updateContentStatus'])->name('updateContentStatus');
});

// Claude Office auth check (Nginx auth_request). Kept outside the auth
// middleware so guests get a 401 instead of a redirect to the login page.
Route::get('office-auth', ClaudeOfficeAuthController::class)->name('claude-office.auth');

Route::middleware(['auth', 'verified', 'confine.reviewer'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('role:Super Admin');
    Route::resource('roles', RoleController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('role:Super Admin');

    // Client portal: the only area of the app that Client and Reviewer accounts are sent to.
    Route::prefix('client')->name('client.')->middleware('client.portal')->group(function () {
        Route::get('dashboard', \App\Http\Controllers\Client\DashboardController::class)->name('dashboard');
        Route::get('projectflow', [\App\Http\Controllers\Client\ProjectFlowController::class, 'index'])->name('projectflow.index');
        Route::get('projectflow/board', [\App\Http\Controllers\Client\ProjectFlowController::class, 'board'])->name('projectflow.board');
        Route::get('projectflow/timeline', [\App\Http\Controllers\Client\ProjectFlowController::class, 'timeline'])->name('projectflow.timeline');
        Route::get('projectflow/team', [\App\Http\Controllers\Client\ProjectFlowController::class, 'team'])->name('projectflow.team');
        Route::get('projectflow/reports', [\App\Http\Controllers\Client\ProjectFlowController::class, 'reports'])->name('projectflow.reports');
        Route::get('meetings', [\App\Http\Controllers\Client\MeetingController::class, 'index'])->name('meetings.index');
        Route::get('meetings/{meeting}/ics', [\App\Http\Controllers\Client\MeetingController::class, 'ics'])->name('meetings.ics');
        Route::get('freelancers', [\App\Http\Controllers\Client\FreelancerController::class, 'index'])->name('freelancers.index');
        Route::get('catalog', [\App\Http\Controllers\Client\CreativeServiceController::class, 'index'])->name('catalog.index');
    });

    // Genial ProjectFlow Module Routes
    Route::prefix('projects')->name('projects.')->group(function () {
        Route::get('dashboard', [ProjectDashboardController::class, 'index'])->name('dashboard');
        Route::get('board', [ProjectBoardController::class, 'index'])->name('board');
        Route::post('store', [ProjectBoardController::class, 'storeProject'])->name('store');
        
        // Tasks & Checklists
        Route::post('tasks', [ProjectBoardController::class, 'storeTask'])->name('tasks.store');
        Route::put('tasks/{task}', [ProjectBoardController::class, 'updateTask'])->name('tasks.update');
        Route::delete('tasks/{task}', [ProjectBoardController::class, 'destroyTask'])->name('tasks.destroy');
        Route::put('tasks/{task}/status', [ProjectBoardController::class, 'updateTaskStatus'])->name('tasks.updateStatus');
        Route::post('tasks/{task}/comments', [ProjectBoardController::class, 'storeComment'])->name('tasks.comments.store');
        Route::put('checklists/{checklist}/toggle', [ProjectBoardController::class, 'toggleChecklist'])->name('checklists.toggle');
        
        // Credentials
        Route::put('credentials/{credential}', [ProjectCredentialController::class, 'update'])->name('credentials.update');
        Route::delete('credentials/{credential}', [ProjectCredentialController::class, 'destroy'])->name('credentials.destroy');
        
        // Navigation / Views
        Route::get('timeline', [ProjectTimelineController::class, 'index'])->name('timeline');
        Route::get('team', [ProjectTeamController::class, 'index'])->name('team');
        Route::get('reports', [ProjectReportController::class, 'index'])->name('reports');
        Route::post('upload-article-image', [ProjectBoardController::class, 'uploadArticleImage'])->name('article.upload-image');

        // Parameterized Project Routes
        Route::match(['put', 'post'], '{project}', [ProjectBoardController::class, 'updateProject'])->whereNumber('project')->name('update');
        Route::put('{project}/toggle-home-visibility', [ProjectBoardController::class, 'toggleHomeVisibility'])->whereNumber('project')->name('toggleHomeVisibility');
        Route::post('{project}/credentials', [ProjectCredentialController::class, 'store'])->whereNumber('project')->name('credentials.store');
        Route::get('{project}/article', [ProjectBoardController::class, 'editArticle'])->whereNumber('project')->name('article.edit');
        Route::post('{project}/article', [ProjectBoardController::class, 'updateArticle'])->whereNumber('project')->name('article.update');

        // Meta Ads Integration Routes
        Route::get('{project}/meta-config/oauth/redirect', [ProjectMetaController::class, 'oauthRedirect'])->whereNumber('project')->name('meta.oauth.redirect');
        Route::get('{project}/meta-config/oauth/callback', [ProjectMetaController::class, 'oauthCallback'])->whereNumber('project')->name('meta.oauth.callback');
        Route::post('{project}/meta-config', [ProjectMetaController::class, 'update'])->whereNumber('project')->name('meta.update');
        Route::post('{project}/meta-config/test', [ProjectMetaController::class, 'testConnection'])->whereNumber('project')->name('meta.test');
        Route::post('{project}/meta-config/sync', [ProjectMetaController::class, 'sync'])->whereNumber('project')->name('meta.sync');
        Route::get('{project}/meta-campaigns', [ProjectMetaController::class, 'getCampaigns'])->whereNumber('project')->name('meta.campaigns');
        Route::delete('{project}/meta-config', [ProjectMetaController::class, 'destroy'])->whereNumber('project')->name('meta.destroy');
        Route::get('{project}/meta-accounts', [ProjectMetaController::class, 'accounts'])->whereNumber('project')->name('meta.accounts.index');
        Route::post('{project}/meta-accounts', [ProjectMetaController::class, 'addAccount'])->whereNumber('project')->name('meta.accounts.store');
        Route::post('{project}/meta-accounts/{config}/default', [ProjectMetaController::class, 'setDefaultAccount'])->whereNumber(['project', 'config'])->name('meta.accounts.default');
        Route::delete('{project}/meta-accounts/{config}', [ProjectMetaController::class, 'destroyAccount'])->whereNumber(['project', 'config'])->name('meta.accounts.destroy');

        // Shopee Open Platform Integration Routes
        Route::get('{project}/shopee-config/oauth/redirect', [ProjectShopeeController::class, 'oauthRedirect'])->whereNumber('project')->name('shopee.oauth.redirect');
        Route::post('{project}/shopee-config', [ProjectShopeeController::class, 'update'])->whereNumber('project')->name('shopee.update');
        Route::post('{project}/shopee-config/test', [ProjectShopeeController::class, 'testConnection'])->whereNumber('project')->name('shopee.test');
        Route::post('{project}/shopee-config/disconnect', [ProjectShopeeController::class, 'disconnect'])->whereNumber('project')->name('shopee.disconnect');
        Route::get('{project}/shopee-connect-links', [\App\Http\Controllers\ProjectFlow\ShopeeConnectLinkController::class, 'index'])->whereNumber('project')->name('shopee.links.index');
        Route::post('{project}/shopee-connect-links', [\App\Http\Controllers\ProjectFlow\ShopeeConnectLinkController::class, 'store'])->whereNumber('project')->name('shopee.links.store');
        Route::delete('{project}/shopee-connect-links/{link}', [\App\Http\Controllers\ProjectFlow\ShopeeConnectLinkController::class, 'destroy'])->whereNumber(['project', 'link'])->name('shopee.links.destroy');
    });

    // Genial FinanceFlow Module Routes
    Route::prefix('finance')->name('finance.')->middleware('role:Super Admin|Admin')->group(function () {
        Route::get('dashboard', [FinanceDashboardController::class, 'index'])->name('dashboard');
        
        Route::get('income', [IncomeController::class, 'index'])->name('income.index');
        Route::post('income', [IncomeController::class, 'store'])->name('income.store');
        Route::put('income/{income}', [IncomeController::class, 'update'])->name('income.update');
        Route::delete('income/{income}', [IncomeController::class, 'destroy'])->name('income.destroy');
        
        Route::get('expense', [ExpenseController::class, 'index'])->name('expense.index');
        Route::post('expense', [ExpenseController::class, 'store'])->name('expense.store');
        Route::put('expense/{expense}', [ExpenseController::class, 'update'])->name('expense.update');
        Route::put('expense/{expense}/approve', [ExpenseController::class, 'approve'])->name('expense.approve');
        Route::delete('expense/{expense}', [ExpenseController::class, 'destroy'])->name('expense.destroy');
        
        Route::get('allocation', [AllocationController::class, 'index'])->name('allocation.index');
        Route::post('allocation', [AllocationController::class, 'store'])->name('allocation.store');
        Route::put('allocation/{allocation}', [AllocationController::class, 'update'])->name('allocation.update');
        Route::post('allocation/{allocation}/sub', [AllocationController::class, 'storeSub'])->name('allocation.storeSub');
        Route::delete('allocation/{allocation}', [AllocationController::class, 'destroy'])->name('allocation.destroy');

        Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
        Route::post('agents', [AgentController::class, 'store'])->name('agents.store');
        Route::put('agents/{agent}', [AgentController::class, 'update'])->name('agents.update');
        Route::delete('agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');
        Route::post('agents/{agent}/regenerate-token', [AgentController::class, 'regenerateToken'])->name('agents.regenerateToken');
        Route::put('agent-commissions/{commission}/pay', [AgentController::class, 'payCommission'])->name('agents.payCommission');
        
        Route::get('reports', [FinancialReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [FinancialReportController::class, 'export'])->name('reports.export');
        
        Route::get('settings', [FinanceSettingController::class, 'index'])->name('settings.index');
        Route::post('settings', [FinanceSettingController::class, 'store'])->name('settings.store');
    });

    // Kalender Konten (AI) Module Routes
    Route::prefix('content-calendar')->name('content-calendar.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ContentCalendarController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ContentCalendarController::class, 'store'])->name('store');
        Route::put('/{contentPlan}', [\App\Http\Controllers\ContentCalendarController::class, 'update'])->name('update');
        Route::delete('/{contentPlan}', [\App\Http\Controllers\ContentCalendarController::class, 'destroy'])->name('destroy');
        Route::post('/generate-ai', [\App\Http\Controllers\ContentCalendarController::class, 'generateAi'])->name('generate');
        Route::post('/refine-ai', [\App\Http\Controllers\ContentCalendarController::class, 'refineAi'])->name('refine');
        Route::post('/settings', [\App\Http\Controllers\ContentCalendarController::class, 'saveSettings'])->name('settings');
        Route::post('/{contentPlan}/approve-freelancer', [\App\Http\Controllers\ContentCalendarController::class, 'approveFreelancerWork'])->name('approve-freelancer');
        Route::put('/{contentPlan}/pay-freelancer', [\App\Http\Controllers\ContentCalendarController::class, 'payFreelancerFee'])->name('pay-freelancer');
        Route::post('/clear-month', [\App\Http\Controllers\ContentCalendarController::class, 'clearMonth'])->name('clear-month');
    });

    // Freelancer Management Module Routes
    Route::prefix('freelancers')->name('freelancers.')->group(function () {
        Route::get('/', [FreelancerController::class, 'index'])->name('index');
        Route::post('/', [FreelancerController::class, 'store'])->name('store');
        Route::put('/{freelancer}', [FreelancerController::class, 'update'])->name('update');
        Route::delete('/{freelancer}', [FreelancerController::class, 'destroy'])->name('destroy');
        Route::post('/{freelancer}/regenerate-token', [FreelancerController::class, 'regenerateToken'])->name('regenerateToken');
        
        // Job Assignments & Payouts
        Route::post('/assignments', [FreelancerController::class, 'storeAssignment'])->name('assignments.store');
        Route::put('/assignments/{assignment}', [FreelancerController::class, 'updateAssignment'])->name('assignments.update');
        Route::put('/assignments/{assignment}/pay', [FreelancerController::class, 'payAssignment'])->name('assignments.pay');
        Route::delete('/assignments/{assignment}', [FreelancerController::class, 'destroyAssignment'])->name('assignments.destroy');
    });

    // Database Komponen Digital Kreatif & Rate Card Module Routes
    Route::prefix('creative-services')->name('creative-services.')->group(function () {
        Route::get('/', [CreativeServiceController::class, 'index'])->name('index');
        Route::get('/api/list', [CreativeServiceController::class, 'apiList'])->name('api.list');
        Route::post('/', [CreativeServiceController::class, 'store'])->name('store');
        Route::put('/{creativeService}', [CreativeServiceController::class, 'update'])->name('update');
        Route::post('/{creativeService}/toggle', [CreativeServiceController::class, 'toggleActive'])->name('toggle');
        Route::delete('/{creativeService}', [CreativeServiceController::class, 'destroy'])->name('destroy');
    });

    // Kalender Agenda Meeting & Google Calendar Sync Module Routes
    Route::prefix('meetings')->name('meetings.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MeetingController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\MeetingController::class, 'store'])->name('store');
        Route::put('/{meeting}', [\App\Http\Controllers\MeetingController::class, 'update'])->name('update');
        Route::delete('/{meeting}', [\App\Http\Controllers\MeetingController::class, 'destroy'])->name('destroy');
        Route::get('/{meeting}/download-ics', [\App\Http\Controllers\MeetingController::class, 'downloadIcs'])->name('download-ics');
        Route::post('/feed-token/regenerate', [\App\Http\Controllers\MeetingController::class, 'regenerateFeedToken'])->name('feed-token.regenerate');
        Route::get('/google/connect', [GoogleController::class, 'connectCalendar'])->name('google.connect');
        Route::post('/google/disconnect', [GoogleController::class, 'disconnectCalendar'])->name('google.disconnect');
    });

    // Shopee Analytics Module Routes (dummy data)
    Route::prefix('shopee')->name('shopee.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ShopeeAnalyticsController::class, 'index'])->name('index');
    });

    // Meta Ads Analytics Module Routes
    Route::prefix('meta-ads')->name('meta-ads.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MetaAdsAnalyticsController::class, 'index'])->name('index');
        Route::get('connect', [\App\Http\Controllers\MetaOAuthController::class, 'connect'])->name('connect');
        Route::get('callback', [\App\Http\Controllers\MetaOAuthController::class, 'callback'])->name('callback');
        Route::post('app', [\App\Http\Controllers\MetaOAuthController::class, 'saveApp'])->middleware('role:Super Admin')->name('app.save');
    });
});

// Live iCalendar (.ics) Feed for Google Calendar Subscription (private, secured by a per-user secret token)
Route::get('/meetings/feed/{token}.ics', [\App\Http\Controllers\MeetingController::class, 'feed'])->name('meetings.feed');
// Old public feed URL without a token: gone, never serves data
Route::get('/meetings/feed.ics', [\App\Http\Controllers\MeetingController::class, 'legacyFeed'])->name('meetings.feed.legacy');


require __DIR__.'/settings.php';

