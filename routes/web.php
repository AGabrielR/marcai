<?php

use App\Http\Controllers\Admin\MaterialController;
use App\Http\Controllers\Admin\SellerInboxController;
use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\ProspectController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\BrowserErrorController;
use App\Http\Controllers\FunnelController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\Panel\AccountController;
use App\Http\Controllers\Panel\AuditController;
use App\Http\Controllers\Panel\QuoteController;
use App\Http\Controllers\Panel\AnnouncementController;
use App\Http\Controllers\Panel\AppointmentController;
use App\Http\Controllers\Panel\ClubController;
use App\Http\Controllers\Panel\PromotionController;
use App\Http\Controllers\Panel\OrderController as PanelOrderController;
use App\Http\Controllers\Panel\CustomerController;
use App\Http\Controllers\Panel\DashboardController as PanelDashboardController;
use App\Http\Controllers\Panel\LocationController;
use App\Http\Controllers\Panel\ProfessionalController;
use App\Http\Controllers\Panel\PaymentController;
use App\Http\Controllers\Panel\PushSubscriptionController;
use App\Http\Controllers\Panel\ReceivedAnnouncementController;
use App\Http\Controllers\Panel\ScheduleBlockController;
use App\Http\Controllers\Panel\ReportController as PanelReportController;
use App\Http\Controllers\Panel\ReviewController as PanelReviewController;
use App\Http\Controllers\Panel\ServiceController;
use App\Http\Controllers\Panel\AssistantController;
use App\Http\Controllers\Panel\OnboardingController;
use App\Http\Controllers\Panel\StandingOrderController;
use App\Http\Controllers\Panel\SettingsController;
use App\Http\Controllers\Panel\TeamController;
use App\Http\Controllers\PublicSite\BookingController;
use App\Http\Controllers\PublicSite\QuoteController as PublicQuoteController;
use App\Http\Controllers\PublicSite\DeviceController;
use App\Http\Controllers\PublicSite\PromotionQuoteController;
use App\Http\Controllers\PublicSite\ReviewController as PublicReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/termos', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacidade', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/guia', [GuideController::class, 'index'])->middleware('central')->name('guide.index');
Route::get('/guia/{mode}', [GuideController::class, 'show'])->middleware('central')->whereIn('mode', array_keys(GuideController::MODES))->name('guide.show');

Route::get('/tls-check', function (\Illuminate\Http\Request $request) {
    $domain = strtolower((string) $request->query('domain'));
    $central = strtolower((string) config('app.central_domain'));

    if ($domain === $central || $domain === 'www.'.$central) {
        return response('ok');
    }

    if (! str_ends_with($domain, '.'.$central)) {
        abort(404);
    }

    $slug = substr($domain, 0, -strlen('.'.$central));

    abort_unless(
        \App\Models\Tenant::where('slug', $slug)->where('active', true)->exists(),
        404
    );

    return response('ok');
})->name('tls-check');

Route::post('/erros-do-navegador', [BrowserErrorController::class, 'store'])
    ->middleware('throttle:browser-errors')
    ->name('browser-errors.store');

Route::post('/presenca', [PresenceController::class, 'store'])
    ->middleware('throttle:presence')
    ->name('presence.store');
Route::post('/presenca/sair', [PresenceController::class, 'destroy'])
    ->middleware('throttle:presence')
    ->name('presence.destroy');

Route::get('/materiais/{key}', [MaterialController::class, 'public'])
    ->middleware(['central', 'throttle:public-page'])
    ->name('materials.public');

Route::get('/pagina-gratis', [\App\Http\Controllers\FreePageController::class, 'show'])
    ->middleware(['central'])
    ->name('free-page');
Route::post('/pagina-gratis', [\App\Http\Controllers\FreePageController::class, 'store'])
    ->middleware(['central', 'throttle:free-page'])
    ->name('free-page.store');
Route::get('/mensalidade/{token}', [\App\Http\Controllers\PlatformPaymentController::class, 'show'])
    ->middleware(['central', 'throttle:public-page'])
    ->name('platform.charge.show');
Route::post('/mensalidade/{token}/pix', [\App\Http\Controllers\PlatformPaymentController::class, 'pix'])
    ->middleware(['central', 'throttle:payment-start'])
    ->name('platform.charge.pix');
Route::post('/mensalidade/{token}/cartao', [\App\Http\Controllers\PlatformPaymentController::class, 'card'])
    ->middleware(['central', 'throttle:payment-start'])
    ->name('platform.charge.card');
Route::post('/mensalidade/{token}/automatica', [\App\Http\Controllers\PlatformPaymentController::class, 'autoRenew'])
    ->middleware(['central', 'throttle:payment-start'])
    ->name('platform.charge.auto');
Route::get('/mensalidade/{token}/situacao', [\App\Http\Controllers\PlatformPaymentController::class, 'status'])
    ->middleware(['central', 'throttle:public-lookup'])
    ->name('platform.charge.status');
Route::post('/pagamentos/marcai', [\App\Http\Controllers\PlatformPaymentController::class, 'notify'])
    ->middleware(['central', 'throttle:payment-webhook'])
    ->name('platform.charge.notify');
Route::post('/funil', [FunnelController::class, 'store'])
    ->middleware(['central', 'throttle:funnel'])
    ->name('funnel.store');

Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->middleware('central')->name('sitemap');

Route::get('/manifest.webmanifest', [AppManifestController::class, 'manifest'])->name('manifest');
Route::get('/app-icon-maskable-{size}.png', [AppManifestController::class, 'maskable'])
    ->whereNumber('size')
    ->name('app-icon.maskable');
Route::get('/app-icon-{size}.png', [AppManifestController::class, 'icon'])
    ->whereNumber('size')
    ->name('app-icon');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['central', 'auth', 'admin', 'team.device'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'));
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/relatorios', [AdminReportController::class, 'index'])->name('reports');

    Route::get('/comunicados', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/comunicados/novo', [AdminAnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/comunicados', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/comunicados/{announcement}', [AdminAnnouncementController::class, 'show'])->whereNumber('announcement')->name('announcements.show');
    Route::get('/comunicados/{announcement}/anexos/{attachment}', [AdminAnnouncementController::class, 'attachment'])->whereNumber(['announcement', 'attachment'])->name('announcements.attachment');
    Route::delete('/comunicados/{announcement}', [AdminAnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('announcements.destroy');

    Route::get('/acessos', [AccessController::class, 'index'])->name('access');

    Route::get('/saude', [SystemHealthController::class, 'index'])->name('health');
    Route::post('/saude/publicar', [SystemHealthController::class, 'requestDeploy'])->middleware('throttle:deploy-request')->name('health.deploy');
    Route::get('/saude/{report}', [SystemHealthController::class, 'show'])->whereNumber('report')->name('health.show');
    Route::post('/saude/{report}/resolver', [SystemHealthController::class, 'resolve'])->whereNumber('report')->name('health.resolve');

    Route::post('/clientes/{tenant}/entrar', [ImpersonationController::class, 'start'])->name('tenants.impersonate');

    Route::get('/financeiro', [BillingController::class, 'index'])->name('billing');
    Route::post('/financeiro/planos', [BillingController::class, 'storePlan'])->name('billing.plans.store');
    Route::put('/financeiro/planos/{plan}', [BillingController::class, 'updatePlan'])->name('billing.plans.update');
    Route::delete('/financeiro/planos/{plan}', [BillingController::class, 'destroyPlan'])->name('billing.plans.destroy');
    Route::post('/financeiro/planos/{plan}/pix', [BillingController::class, 'updatePlanPix'])->name('billing.plans.pix');
    Route::post('/financeiro/clientes/{tenant}/cobranca', [BillingController::class, 'sendCharge'])->name('billing.charge');
    Route::post('/financeiro/mensalidades/{charge}/pago', [BillingController::class, 'markChargePaid'])->whereNumber('charge')->name('billing.charges.paid');
    Route::delete('/financeiro/mensalidades/{charge}/pago', [BillingController::class, 'markChargeUnpaid'])->whereNumber('charge')->name('billing.charges.unpaid');
    Route::post('/financeiro/repasses/{payout}/pago', [BillingController::class, 'markPayoutPaid'])->whereNumber('payout')->name('billing.payouts.paid');
    Route::post('/financeiro/parceiros', [BillingController::class, 'storePartner'])->name('billing.partners.store');
    Route::put('/financeiro/parceiros/{partner}', [BillingController::class, 'updatePartner'])->name('billing.partners.update');
    Route::delete('/financeiro/parceiros/{partner}', [BillingController::class, 'destroyPartner'])->name('billing.partners.destroy');
    Route::post('/financeiro/custos', [BillingController::class, 'storeCost'])->name('billing.costs.store');
    Route::put('/financeiro/custos/{cost}', [BillingController::class, 'updateCost'])->name('billing.costs.update');
    Route::delete('/financeiro/custos/{cost}', [BillingController::class, 'destroyCost'])->name('billing.costs.destroy');
    Route::post('/financeiro/alteracoes/{change}/aprovar', [BillingController::class, 'approveChange'])->name('billing.changes.approve');
    Route::post('/financeiro/alteracoes/{change}/recusar', [BillingController::class, 'rejectChange'])->name('billing.changes.reject');
    Route::post('/financeiro/assinaturas', [BillingController::class, 'storeSubscription'])->name('billing.subscriptions.store');
    Route::put('/financeiro/assinaturas/{subscription}', [BillingController::class, 'updateSubscription'])->name('billing.subscriptions.update');
    Route::delete('/financeiro/assinaturas/{subscription}', [BillingController::class, 'destroySubscription'])->name('billing.subscriptions.destroy');

});

Route::middleware(['central', 'auth', 'sales', 'team.device'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/minhas-vendas', [SalesController::class, 'index'])->name('sales');
    Route::get('/materiais', [MaterialController::class, 'index'])->name('materials');
    Route::get('/guia-do-vendedor', [MaterialController::class, 'guide'])->name('seller-guide');
    Route::get('/materiais/{key}/{type}', [MaterialController::class, 'download'])->whereIn('type', ['pdf', 'pptx'])->name('materials.download');
    Route::get('/avisos/{announcement}', [SellerInboxController::class, 'open'])->whereNumber('announcement')->name('seller.announcements.open');
    Route::post('/avisos/{announcement}/lido', [SellerInboxController::class, 'read'])->whereNumber('announcement')->name('seller.announcements.read');
    Route::get('/avisos/{announcement}/anexos/{attachment}', [SellerInboxController::class, 'attachment'])->whereNumber(['announcement', 'attachment'])->name('seller.announcements.attachment');

    Route::get('/prospeccao', [ProspectController::class, 'index'])->name('prospects.index');
    Route::post('/prospeccao', [ProspectController::class, 'store'])->name('prospects.store');
    Route::post('/prospeccao/importar', [ProspectController::class, 'import'])->name('prospects.import');
    Route::put('/prospeccao/mensagens', [ProspectController::class, 'messages'])->name('prospects.messages');
    Route::put('/prospeccao/{prospect}', [ProspectController::class, 'update'])->whereNumber('prospect')->name('prospects.update');
    Route::delete('/prospeccao/{prospect}', [ProspectController::class, 'destroy'])->whereNumber('prospect')->name('prospects.destroy');
    Route::post('/prospeccao/{prospect}/pagina', [ProspectController::class, 'demo'])->whereNumber('prospect')->name('prospects.demo');
    Route::post('/prospeccao/{prospect}/logo', [ProspectController::class, 'logo'])->whereNumber('prospect')->name('prospects.logo');
    Route::post('/prospeccao/{prospect}/renovar', [ProspectController::class, 'renew'])->whereNumber('prospect')->name('prospects.renew');
    Route::post('/prospeccao/{prospect}/enviada', [ProspectController::class, 'sent'])->whereNumber('prospect')->name('prospects.sent');
    Route::post('/prospeccao/{prospect}/agenda', [ProspectController::class, 'agenda'])->whereNumber('prospect')->name('prospects.agenda');
    Route::post('/prospeccao/{prospect}/converter', [ProspectController::class, 'convert'])->whereNumber('prospect')->name('prospects.convert');

    Route::get('/minha-conta', [\App\Http\Controllers\Admin\AccountController::class, 'edit'])->name('account');
    Route::put('/minha-conta/pix', [\App\Http\Controllers\Admin\AccountController::class, 'updatePix'])->name('account.pix');
    Route::put('/minha-conta/senha', [PasswordController::class, 'update'])->name('account.password');
    Route::post('/minha-conta/foto', [\App\Http\Controllers\ProfilePhotoController::class, 'update'])->name('account.photo');
    Route::delete('/minha-conta/foto', [\App\Http\Controllers\ProfilePhotoController::class, 'destroy'])->name('account.photo.destroy');

    Route::resource('tenants', TenantController::class)->except(['show'])->parameters(['tenants' => 'tenant']);
    Route::patch('tenants/{tenant}/toggle', [TenantController::class, 'toggle'])->name('tenants.toggle');
});

Route::middleware('tenant')->group(function () {
    Route::get('/painel/entrar', [ImpersonationController::class, 'enter'])
        ->middleware('signed:relative')
        ->name('panel.impersonate');

    Route::get('/disponibilidade', [BookingController::class, 'availability'])->middleware('throttle:public-lookup')->name('booking.availability');
    Route::post('/demonstracao/visita', \App\Http\Controllers\PublicSite\DemoViewController::class)->middleware('throttle:presence')->name('demo.view');
    Route::post('/agendar', [BookingController::class, 'store'])->middleware('throttle:public-booking')->name('booking.store');
    Route::post('/pedido', [BookingController::class, 'storeOrder'])->middleware('throttle:public-booking')->name('order.store');
    Route::get('/agendamento/{code}', [BookingController::class, 'confirmation'])->middleware('throttle:public-page')->name('booking.confirmation');
    Route::post('/agendamento/{code}/comprovante', [\App\Http\Controllers\PublicSite\DepositController::class, 'receipt'])->middleware('throttle:deposit-receipt')->name('booking.deposit-receipt');
    Route::get('/orcamento', [PublicQuoteController::class, 'create'])->name('quote.create');
    Route::post('/orcamento', [PublicQuoteController::class, 'store'])->middleware('throttle:quote-request')->name('quote.store');
    Route::get('/orcamento/{code}', [PublicQuoteController::class, 'show'])->middleware('throttle:public-page')->name('quote.show');
    Route::get('/orcamento/{code}/disponibilidade', [PublicQuoteController::class, 'availability'])->middleware('throttle:public-lookup')->name('quote.availability');
    Route::post('/orcamento/{code}/agendar', [PublicQuoteController::class, 'book'])->middleware('throttle:quote-action')->name('quote.book');
    Route::post('/orcamento/{code}/sinal/pix', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'quoteStart'])->middleware('throttle:payment-start')->name('quote.deposit.pix');
    Route::get('/orcamento/{code}/sinal/situacao', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'quoteStatus'])->middleware('throttle:public-lookup')->name('quote.deposit.status');
    Route::post('/orcamento/{code}/comprovante', [PublicQuoteController::class, 'receipt'])->middleware('throttle:quote-action')->name('quote.receipt');
    Route::post('/orcamento/{code}/rascunho/aprovar', [PublicQuoteController::class, 'approveDraft'])->middleware('throttle:quote-action')->name('quote.draft.approve');
    Route::post('/orcamento/{code}/rascunho/ajuste', [PublicQuoteController::class, 'requestDraftChange'])->middleware('throttle:quote-action')->name('quote.draft.change');
    Route::get('/orcamento/{code}/fotos/{attachment}', [PublicQuoteController::class, 'image'])->whereNumber('attachment')->middleware('throttle:public-lookup')->name('quote.image');
    Route::post('/este-aparelho/esquecer', [DeviceController::class, 'forget'])->middleware('throttle:public-device')->name('device.forget');
    Route::post('/promocao/previa', PromotionQuoteController::class)->middleware('throttle:promotion-quote')->name('promotion.quote');
    Route::get('/atalho/{customer}', [DeviceController::class, 'link'])->whereNumber('customer')->middleware('throttle:public-device')->name('shortcut.link');
    Route::post('/atalho/confirmar', [DeviceController::class, 'claim'])->middleware('throttle:public-device')->name('shortcut.claim');
    Route::post('/agendamento/{code}/pagamento', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'start'])->middleware('throttle:payment-start')->name('payment.start');
    Route::get('/agendamento/{code}/pagamento', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'status'])->middleware('throttle:public-lookup')->name('payment.status');
    Route::get('/pagamentos/notificacao', fn () => response('Endereço de avisos de pagamento do Marcaí. Ele não abre no navegador: é usado pelo Mercado Pago. Se você chegou aqui para configurar, cole este endereço no campo de URL dos Webhooks da sua aplicação.', 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->middleware('throttle:public-page')->name('payment.notify.info');
    Route::post('/pagamentos/notificacao', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'notify'])->middleware('throttle:payment-webhook')->name('payment.notify');
    Route::get('/clube/mensalidade/{token}', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'clubCharge'])->middleware('throttle:public-page')->name('club.charge.pay');
    Route::post('/clube/mensalidade/{token}/pix', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'clubStart'])->middleware('throttle:payment-start')->name('club.charge.start');
    Route::get('/clube/mensalidade/{token}/situacao', [\App\Http\Controllers\PublicSite\OnlinePaymentController::class, 'clubStatus'])->middleware('throttle:public-lookup')->name('club.charge.status');
    Route::get('/avaliacao/{code}', [PublicReviewController::class, 'create'])->middleware('throttle:public-page')->name('review.create');
    Route::post('/avaliacao/{code}', [PublicReviewController::class, 'store'])->middleware('throttle:review-submit')->name('review.store');
});

Route::middleware(['tenant', 'auth', 'tenant.user'])->prefix('painel')->name('panel.')->group(function () {
    Route::get('/', fn () => redirect()->route('panel.dashboard'));
    Route::get('/dashboard', [PanelDashboardController::class, 'index'])->name('dashboard');

    Route::post('/sair-do-cliente', [ImpersonationController::class, 'leave'])->name('impersonate.leave');

    Route::post('/push/inscrever', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('/push/cancelar', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');

    Route::get('/agendamentos', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('/agendamentos/novo', [AppointmentController::class, 'create'])->name('appointments.create');
    Route::post('/agendamentos', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::get('/agendamentos/disponibilidade', [AppointmentController::class, 'availability'])->name('appointments.availability');
    Route::post('/agendamentos/previsao', [AppointmentController::class, 'preview'])->name('appointments.preview');
    Route::get('/agendamentos/familia', [AppointmentController::class, 'familyByPhone'])->middleware('throttle:public-lookup')->name('appointments.family');
    Route::get('/pedidos/novo', [PanelOrderController::class, 'create'])->name('orders.create');
    Route::post('/pedidos', [PanelOrderController::class, 'store'])->name('orders.store');
    Route::delete('/recorrencias/{series}', [AppointmentController::class, 'destroySeries'])->name('appointments.series.destroy');
    Route::patch('/agendamentos/{appointment}/reagendar', [AppointmentController::class, 'reschedule'])->name('appointments.reschedule');
    Route::get('/agendamentos/{appointment}/troca', [AppointmentController::class, 'swapCandidates'])->name('appointments.swap-candidates');
    Route::patch('/agendamentos/{appointment}/trocar', [AppointmentController::class, 'swap'])->name('appointments.swap');
    Route::get('/agendamentos/{appointment}/familia', [AppointmentController::class, 'family'])->name('appointments.family.show');
    Route::patch('/agendamentos/{appointment}/cliente', [AppointmentController::class, 'assignCustomer'])->name('appointments.customer');
    Route::patch('/agendamentos/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
    Route::delete('/agendamentos/{appointment}', [AppointmentController::class, 'destroy'])->name('appointments.destroy');

    Route::put('/configuracoes/senha', [PasswordController::class, 'update'])->name('settings.password');

    Route::get('/ajuda', [\App\Http\Controllers\Panel\HelpController::class, 'show'])->name('help');

    Route::get('/minha-conta', [AccountController::class, 'edit'])->name('account');
    Route::put('/minha-conta/pix', [AccountController::class, 'updateDepositPix'])->name('account.deposit-pix');
    Route::put('/minha-conta/senha', [PasswordController::class, 'update'])->name('account.password');
    Route::post('/minha-conta/foto', [\App\Http\Controllers\ProfilePhotoController::class, 'update'])->name('account.photo');
    Route::delete('/minha-conta/foto', [\App\Http\Controllers\ProfilePhotoController::class, 'destroy'])->name('account.photo.destroy');

    Route::get('/avisos/{announcement}', [ReceivedAnnouncementController::class, 'open'])->whereNumber('announcement')->name('announcements.open');
    Route::post('/avisos/{announcement}/lido', [ReceivedAnnouncementController::class, 'read'])->whereNumber('announcement')->name('announcements.read');
    Route::get('/avisos/{announcement}/anexos/{attachment}', [ReceivedAnnouncementController::class, 'attachment'])->whereNumber(['announcement', 'attachment'])->name('announcements.received.attachment');

    Route::middleware('tenant.owner')->group(function () {
        Route::get('/cobrancas', [PaymentController::class, 'index'])->name('payments.index')->middleware('module:payments');
        Route::patch('/agendamentos/{appointment}/pagamento', [PaymentController::class, 'confirm'])->name('payments.confirm');
        Route::delete('/agendamentos/{appointment}/pagamento', [PaymentController::class, 'undo'])->name('payments.undo');
        Route::patch('/agendamentos/{appointment}/cobrado', [PaymentController::class, 'charged'])->name('payments.charged');

        Route::get('/bloqueios', [ScheduleBlockController::class, 'index'])->name('blocks.index');
        Route::get('/bloqueios/novo', [ScheduleBlockController::class, 'create'])->name('blocks.create');
        Route::post('/bloqueios/previsao', [ScheduleBlockController::class, 'preview'])->name('blocks.preview');
        Route::post('/bloqueios', [ScheduleBlockController::class, 'store'])->name('blocks.store');
        Route::get('/bloqueios/{block}', [ScheduleBlockController::class, 'show'])->name('blocks.show');
        Route::get('/bloqueios/{block}/editar', [ScheduleBlockController::class, 'edit'])->name('blocks.edit');
        Route::put('/bloqueios/{block}', [ScheduleBlockController::class, 'update'])->name('blocks.update');
        Route::delete('/bloqueios/{block}', [ScheduleBlockController::class, 'destroy'])->name('blocks.destroy');

        Route::get('/servicos', [ServiceController::class, 'index'])->name('services.index');
        Route::get('/servicos/novo', [ServiceController::class, 'create'])->name('services.create');
        Route::post('/servicos', [ServiceController::class, 'store'])->name('services.store');
        Route::get('/servicos/{service}/editar', [ServiceController::class, 'edit'])->name('services.edit');
        Route::put('/servicos/{service}', [ServiceController::class, 'update'])->name('services.update');
        Route::patch('/servicos/{service}/toggle', [ServiceController::class, 'toggle'])->name('services.toggle');
        Route::delete('/servicos/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');

        Route::get('/locais', [LocationController::class, 'index'])->name('locations.index');
        Route::get('/locais/novo', [LocationController::class, 'create'])->name('locations.create');
        Route::post('/locais', [LocationController::class, 'store'])->name('locations.store');
        Route::get('/locais/{location}/editar', [LocationController::class, 'edit'])->name('locations.edit');
        Route::put('/locais/{location}', [LocationController::class, 'update'])->name('locations.update');
        Route::patch('/locais/{location}/toggle', [LocationController::class, 'toggle'])->name('locations.toggle');
        Route::delete('/locais/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');

        Route::get('/profissionais', [ProfessionalController::class, 'index'])->name('professionals.index');
        Route::get('/profissionais/novo', [ProfessionalController::class, 'create'])->name('professionals.create');
        Route::post('/profissionais', [ProfessionalController::class, 'store'])->name('professionals.store');
        Route::get('/profissionais/{professional}/editar', [ProfessionalController::class, 'edit'])->name('professionals.edit');
        Route::put('/profissionais/{professional}', [ProfessionalController::class, 'update'])->name('professionals.update');
        Route::patch('/profissionais/{professional}/toggle', [ProfessionalController::class, 'toggle'])->name('professionals.toggle');
        Route::post('/profissionais/{professional}/foto', [ProfessionalController::class, 'photo'])->name('professionals.photo');
        Route::delete('/profissionais/{professional}/foto', [ProfessionalController::class, 'removePhoto'])->name('professionals.photo.destroy');
        Route::delete('/profissionais/{professional}', [ProfessionalController::class, 'destroy'])->name('professionals.destroy');

        Route::get('/relatorios', [PanelReportController::class, 'index'])->name('reports');
        Route::get('/relatorios/planilha', [PanelReportController::class, 'export'])->name('reports.export');
        Route::get('/relatorios/receitas-do-mes', [PanelReportController::class, 'monthly'])->name('reports.monthly');

        Route::get('/avaliacoes', [PanelReviewController::class, 'index'])->name('reviews.index')->middleware('module:reviews');
        Route::post('/avaliacoes', [PanelReviewController::class, 'store'])->name('reviews.store')->middleware('module:reviews');
        Route::delete('/avaliacoes/{review}', [PanelReviewController::class, 'destroy'])->name('reviews.destroy')->middleware('module:reviews');

        Route::get('/configuracoes', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/configuracoes', [SettingsController::class, 'updateSettings'])->name('settings.update');
        Route::put('/configuracoes/horarios', [SettingsController::class, 'updateHours'])->name('settings.hours');
        Route::put('/configuracoes/sinal', [\App\Http\Controllers\Panel\DepositController::class, 'settings'])->name('settings.deposit');
        Route::patch('/agendamentos/{appointment}/sinal/confirmar', [\App\Http\Controllers\Panel\DepositController::class, 'confirm'])->name('appointments.deposit.confirm');
        Route::patch('/agendamentos/{appointment}/sinal/recusar', [\App\Http\Controllers\Panel\DepositController::class, 'refuse'])->name('appointments.deposit.refuse');
        Route::get('/agendamentos/{appointment}/sinal/comprovante', [\App\Http\Controllers\Panel\DepositController::class, 'proof'])->name('appointments.deposit.proof');
        Route::put('/configuracoes/modulos', [SettingsController::class, 'updateModules'])->name('settings.modules');
        Route::post('/configuracoes/abrir-agenda', [SettingsController::class, 'openAgenda'])->name('settings.open-agenda');
        Route::post('/configuracoes/aparencia', [SettingsController::class, 'updateAppearance'])->name('settings.appearance');
        Route::post('/configuracoes/pagamento-online/conta', [\App\Http\Controllers\Panel\OnlinePaymentController::class, 'connect'])->name('settings.payments.connect');
        Route::post('/configuracoes/pagamento-online/teste', [\App\Http\Controllers\Panel\OnlinePaymentController::class, 'test'])->middleware('throttle:payment-start')->name('settings.payments.test');
        Route::delete('/configuracoes/pagamento-online/conta', [\App\Http\Controllers\Panel\OnlinePaymentController::class, 'disconnect'])->name('settings.payments.disconnect');
        Route::put('/configuracoes/pagamento-online', [\App\Http\Controllers\Panel\OnlinePaymentController::class, 'update'])->name('settings.payments.update');
        Route::put('/configuracoes/domicilio', [\App\Http\Controllers\Panel\ServiceAreaController::class, 'toggle'])->name('settings.home');
        Route::post('/configuracoes/domicilio/regioes', [\App\Http\Controllers\Panel\ServiceAreaController::class, 'store'])->name('settings.areas.store');
        Route::put('/configuracoes/domicilio/regioes/{area}', [\App\Http\Controllers\Panel\ServiceAreaController::class, 'update'])->whereNumber('area')->name('settings.areas.update');
        Route::delete('/configuracoes/domicilio/regioes/{area}', [\App\Http\Controllers\Panel\ServiceAreaController::class, 'destroy'])->whereNumber('area')->name('settings.areas.destroy');

        Route::get('/promocoes', [PromotionController::class, 'index'])->name('promotions.index')->middleware('module:promotions');
        Route::get('/promocoes/nova', [PromotionController::class, 'create'])->name('promotions.create')->middleware('module:promotions');
        Route::post('/promocoes', [PromotionController::class, 'store'])->name('promotions.store')->middleware('module:promotions');
        Route::get('/promocoes/{promotion}/editar', [PromotionController::class, 'edit'])->whereNumber('promotion')->name('promotions.edit')->middleware('module:promotions');
        Route::put('/promocoes/{promotion}', [PromotionController::class, 'update'])->whereNumber('promotion')->name('promotions.update')->middleware('module:promotions');
        Route::patch('/promocoes/{promotion}/toggle', [PromotionController::class, 'toggle'])->whereNumber('promotion')->name('promotions.toggle')->middleware('module:promotions');
        Route::delete('/promocoes/{promotion}', [PromotionController::class, 'destroy'])->whereNumber('promotion')->name('promotions.destroy')->middleware('module:promotions');
        Route::get('/clube', [ClubController::class, 'index'])->name('club.index')->middleware('module:club');
        Route::get('/clube/novo', [ClubController::class, 'create'])->name('club.create')->middleware('module:club');
        Route::post('/clube', [ClubController::class, 'store'])->name('club.store')->middleware('module:club');
        Route::get('/clube/{plan}/editar', [ClubController::class, 'edit'])->whereNumber('plan')->name('club.edit')->middleware('module:club');
        Route::put('/clube/{plan}', [ClubController::class, 'update'])->whereNumber('plan')->name('club.update')->middleware('module:club');
        Route::patch('/clube/{plan}/toggle', [ClubController::class, 'toggle'])->whereNumber('plan')->name('club.toggle')->middleware('module:club');
        Route::delete('/clube/{plan}', [ClubController::class, 'destroy'])->whereNumber('plan')->name('club.destroy')->middleware('module:club');
        Route::post('/clube/membros', [ClubController::class, 'storeMember'])->name('club.members.store')->middleware('module:club');
        Route::patch('/clube/membros/{membership}', [ClubController::class, 'updateMember'])->name('club.members.update')->middleware('module:club');
        Route::put('/clube/membros/{membership}', [ClubController::class, 'editMember'])->name('club.members.edit')->middleware('module:club');
        Route::patch('/clube/mensalidades/{charge}/pagamento', [ClubController::class, 'payCharge'])->name('club.charges.pay')->middleware('module:club');
        Route::delete('/clube/mensalidades/{charge}/pagamento', [ClubController::class, 'undoCharge'])->name('club.charges.undo')->middleware('module:club');
        Route::patch('/clube/mensalidades/{charge}/cobrado', [ClubController::class, 'chargedCharge'])->name('club.charges.charged')->middleware('module:club');
        Route::patch('/agendamentos/{appointment}/clube', [ClubController::class, 'coverage'])->name('club.coverage')->middleware('module:club');
        Route::get('/divulgar', [OnboardingController::class, 'promote'])->name('promote');
        Route::post('/divulgar/compartilhado', [OnboardingController::class, 'shared'])->name('promote.shared');
        Route::post('/primeiros-passos/esconder', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
        Route::get('/assistente', [AssistantController::class, 'show'])->name('assistant')->middleware('module:assistant');
        Route::post('/assistente/mensagens', [AssistantController::class, 'send'])->name('assistant.send')->middleware(['module:assistant', 'throttle:assistant']);
        Route::post('/assistente/mensagens/{message}/acoes/{index}', [AssistantController::class, 'apply'])->whereNumber(['message', 'index'])->name('assistant.apply')->middleware('module:assistant');
        Route::delete('/assistente/mensagens/{message}/acoes/{index}', [AssistantController::class, 'discard'])->whereNumber(['message', 'index'])->name('assistant.discard')->middleware('module:assistant');
        Route::delete('/assistente', [AssistantController::class, 'clear'])->name('assistant.clear')->middleware('module:assistant');
        Route::get('/clube/membros/{membership}/pedidos-fixos/novo', [StandingOrderController::class, 'create'])->name('club.standing.create')->middleware('module:club');
        Route::post('/clube/membros/{membership}/pedidos-fixos', [StandingOrderController::class, 'store'])->name('club.standing.store')->middleware('module:club');
        Route::get('/clube/pedidos-fixos/{standing}/editar', [StandingOrderController::class, 'edit'])->whereNumber('standing')->name('club.standing.edit')->middleware('module:club');
        Route::put('/clube/pedidos-fixos/{standing}', [StandingOrderController::class, 'update'])->whereNumber('standing')->name('club.standing.update')->middleware('module:club');
        Route::patch('/clube/pedidos-fixos/{standing}/toggle', [StandingOrderController::class, 'toggle'])->whereNumber('standing')->name('club.standing.toggle')->middleware('module:club');
        Route::delete('/clube/pedidos-fixos/{standing}', [StandingOrderController::class, 'destroy'])->whereNumber('standing')->name('club.standing.destroy')->middleware('module:club');
        Route::get('/clube/membros/{membership}/horarios-fixos/novo', [StandingOrderController::class, 'create'])->name('club.fixed.create')->middleware('module:club');
        Route::post('/clube/membros/{membership}/horarios-fixos', [StandingOrderController::class, 'store'])->name('club.fixed.store')->middleware('module:club');
        Route::get('/clube/horarios-fixos/{standing}/editar', [StandingOrderController::class, 'edit'])->whereNumber('standing')->name('club.fixed.edit')->middleware('module:club');
        Route::put('/clube/horarios-fixos/{standing}', [StandingOrderController::class, 'update'])->whereNumber('standing')->name('club.fixed.update')->middleware('module:club');
        Route::patch('/clube/horarios-fixos/{standing}/toggle', [StandingOrderController::class, 'toggle'])->whereNumber('standing')->name('club.fixed.toggle')->middleware('module:club');
        Route::delete('/clube/horarios-fixos/{standing}', [StandingOrderController::class, 'destroy'])->whereNumber('standing')->name('club.fixed.destroy')->middleware('module:club');

        Route::get('/clientes', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/clientes/{customer}/editar', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/clientes/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/clientes/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/clientes/{customer}/juntar', [CustomerController::class, 'merge'])->name('customers.merge');
        Route::post('/clientes/{customer}/separado', [CustomerController::class, 'keepSeparate'])->name('customers.separate');

        Route::get('/comunicados', [AnnouncementController::class, 'index'])->name('announcements.index')->middleware('module:announcements');
        Route::get('/comunicados/novo', [AnnouncementController::class, 'create'])->name('announcements.create')->middleware('module:announcements');
        Route::post('/comunicados', [AnnouncementController::class, 'store'])->name('announcements.store')->middleware('module:announcements');
        Route::get('/comunicados/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement')->name('announcements.show')->middleware('module:announcements');
        Route::get('/comunicados/{announcement}/anexos/{attachment}', [AnnouncementController::class, 'attachment'])->whereNumber(['announcement', 'attachment'])->name('announcements.attachment')->middleware('module:announcements');
        Route::delete('/comunicados/{announcement}', [AnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('announcements.destroy')->middleware('module:announcements');

        Route::get('/equipe', [TeamController::class, 'index'])->name('team.index');
        Route::get('/equipe/novo', [TeamController::class, 'create'])->name('team.create');
        Route::post('/equipe', [TeamController::class, 'store'])->name('team.store');
        Route::get('/equipe/{member}/editar', [TeamController::class, 'edit'])->name('team.edit');
        Route::put('/equipe/{member}', [TeamController::class, 'update'])->name('team.update');
        Route::patch('/equipe/{member}/toggle', [TeamController::class, 'toggle'])->name('team.toggle');

        Route::get('/historico', [AuditController::class, 'index'])->name('audit.index');

        Route::get('/orcamentos', [QuoteController::class, 'index'])->name('quotes.index');
        Route::post('/orcamentos/{quote}/responder', [QuoteController::class, 'respond'])->whereNumber('quote')->name('quotes.respond');
        Route::post('/orcamentos/{quote}/recusar', [QuoteController::class, 'refuse'])->whereNumber('quote')->name('quotes.refuse');
        Route::post('/orcamentos/{quote}/sinal', [QuoteController::class, 'confirmDeposit'])->whereNumber('quote')->name('quotes.deposit.confirm');
        Route::post('/orcamentos/{quote}/sinal/nao-recebi', [QuoteController::class, 'refuseDeposit'])->whereNumber('quote')->name('quotes.deposit.refuse');
        Route::post('/orcamentos/{quote}/rascunho', [QuoteController::class, 'sendDraft'])->whereNumber('quote')->name('quotes.draft.send');
        Route::post('/orcamentos/{quote}/rascunho/pular', [QuoteController::class, 'skipDraft'])->whereNumber('quote')->name('quotes.draft.skip');
        Route::put('/orcamentos/pix', [QuoteController::class, 'updateSettings'])->name('quotes.settings');
        Route::get('/orcamentos/{quote}/fotos/{attachment}', [QuoteController::class, 'image'])->whereNumber(['quote', 'attachment'])->name('quotes.image');
    });
});
