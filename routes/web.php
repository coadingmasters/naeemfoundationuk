<?php

use App\Http\Controllers\Admin\AnnualReportController as AdminAnnualReportController;
use App\Http\Controllers\Admin\AppealController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CauseController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DonationController as AdminDonationController;
use App\Http\Controllers\Admin\HajjRegistrationController as AdminHajjRegistrationController;
use App\Http\Controllers\Admin\JobApplicationController as AdminJobApplicationController;
use App\Http\Controllers\Admin\VolunteerController as AdminVolunteerController;
use App\Http\Controllers\Admin\HajjStepVideoController;
use App\Http\Controllers\Admin\HajjVideoController;
use App\Http\Controllers\Admin\HeroSlideController;
use App\Http\Controllers\Admin\NewsPostController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrphanController as AdminOrphanController;
use App\Http\Controllers\Admin\PageHeroController;
use App\Http\Controllers\Admin\PageVideoController;
use App\Http\Controllers\Admin\SeasonController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\AnnualReportController;
use App\Http\Controllers\AskMuftiController;
use App\Http\Controllers\Admin\CommunityVideoController;
use App\Http\Controllers\CambodiaEducationController;
use App\Http\Controllers\CareerController;
use App\Http\Controllers\CommunityCentreController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\DonorAccountController;
use App\Http\Controllers\EducationSponsorshipsController;
use App\Http\Controllers\GoCardlessController;
use App\Http\Controllers\PayPalController;
use App\Http\Controllers\ProductCartController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\EidGiftsController;
use App\Http\Controllers\FidyaController;
use App\Http\Controllers\FoodSustenanceController;
use App\Http\Controllers\HajjController;
use App\Http\Controllers\HealthcareController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\ProstheticLimbController;
use App\Http\Controllers\RamadanFoodPacksController;
use App\Http\Controllers\RamadanTimetableController;
use App\Http\Controllers\SadaqahController;
use App\Http\Controllers\SehriIftarController;
use App\Http\Controllers\SustainableLivelihoodController;
use App\Http\Controllers\VolunteerController;
use App\Http\Controllers\WaterWellController;
use App\Http\Controllers\ZakatUlFitrController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/content-feed.json', \App\Http\Controllers\ContentFeedController::class)->name('content.feed');
Route::view('/about', 'about')->name('about');
Route::view('/history', 'history')->name('history');
Route::view('/careers', 'career')->name('careers');
Route::post('/careers/apply', [CareerController::class, 'store'])->name('careers.apply');
Route::get('/annual-report', [AnnualReportController::class, 'index'])->name('annual-report');
Route::get('/news-and-press', [NewsController::class, 'index'])->name('news');
Route::get('/news-and-press/{slug}', [NewsController::class, 'show'])->name('news.show');
Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');
Route::view('/zakat', 'zakat')->name('zakat');
Route::view('/zakat-calculator', 'zakat-calculator')->name('zakat-calculator');
Route::view('/dhul-hajj', 'dhul-hajj')->name('dhul-hajj');
Route::view('/qurbani', 'qurbani')->name('qurbani');
Route::get('/fidya-and-kaffarah', [FidyaController::class, 'index'])->name('fidya');
Route::get('/sadaqah', [SadaqahController::class, 'index'])->name('sadaqah');
Route::get('/sehri-and-iftar', [SehriIftarController::class, 'index'])->name('sehri-iftar');
Route::get('/water-well', [WaterWellController::class, 'index'])->name('water-well');
Route::get('/healthcare', [HealthcareController::class, 'index'])->name('healthcare');
Route::get('/food-and-sustenance', [FoodSustenanceController::class, 'index'])->name('food-sustenance');
Route::get('/education-sponsorships', [EducationSponsorshipsController::class, 'index'])->name('education-sponsorships');
Route::view('/hostel-for-students-orphans', 'hostel-for-students-orphans')->name('hostel-for-students-orphans');
Route::view('/clean-water', 'clean-water')->name('clean-water');
Route::get('/orphans-sponsorships', [\App\Http\Controllers\OrphanController::class, 'index'])->name('orphans-sponsorships');
Route::get('/orphans/{orphan}', [\App\Http\Controllers\OrphanController::class, 'show'])->name('orphans.show');
// Students from the Binoria sponsorship API (see App\Services\SponsorStudents).
Route::get('/sponsor-a-student/{id}', [\App\Http\Controllers\OrphanController::class, 'student'])->whereNumber('id')->name('sponsor-students.show');
Route::view('/food-appeal', 'food-appeal')->name('food-appeal');
Route::view('/widows', 'widows')->name('widows');
Route::view('/sadaqah-jariyah', 'sadaqah-jariyah')->name('sadaqah-jariyah');
Route::view('/lillah', 'lillah')->name('lillah');
Route::view('/aqiqah', 'aqiqah')->name('aqiqah');
Route::view('/kaffarah', 'kaffarah')->name('kaffarah');
Route::get('/sustainable-livelihood', [SustainableLivelihoodController::class, 'index'])->name('sustainable-livelihood');
Route::get('/cambodia-education-welfare', [CambodiaEducationController::class, 'index'])->name('cambodia-education-welfare');
Route::get('/prosthetic-limb', [ProstheticLimbController::class, 'index'])->name('prosthetic-limb');
Route::get('/ramadan-calendar', [RamadanTimetableController::class, 'index'])->name('ramadan-calendar');
Route::view('/schedule-ramadan-giving', 'schedule-ramadan-giving')->name('schedule-ramadan-giving');
Route::view('/schedule-friday-giving', 'schedule-friday-giving')->name('schedule-friday-giving');
// Same scheduler page, recurring every day / every month instead of every Friday.
Route::view('/schedule-daily-giving', 'schedule-friday-giving', ['mode' => 'daily'])->name('schedule-daily-giving');
Route::view('/schedule-monthly-giving', 'schedule-friday-giving', ['mode' => 'monthly'])->name('schedule-monthly-giving');
Route::get('/zakat-ul-fitr', [ZakatUlFitrController::class, 'index'])->name('zakat-ul-fitr');
Route::get('/eid-gifts-for-children', [EidGiftsController::class, 'index'])->name('eid-gifts');
Route::get('/ramadan-food-packs', [RamadanFoodPacksController::class, 'index'])->name('ramadan-food-packs');
Route::get('/hajj-2027', [HajjController::class, 'index'])->name('hajj');
Route::post('/hajj-2027/register', [HajjController::class, 'register'])->name('hajj.register');
Route::get('/community-centre', [CommunityCentreController::class, 'index'])->name('community-centre');
Route::post('/community-centre/enquiry', [CommunityCentreController::class, 'enquire'])->name('community-centre.enquire');
Route::get('/ask-a-mufti', [AskMuftiController::class, 'index'])->name('ask-mufti');
Route::post('/ask-a-mufti', [AskMuftiController::class, 'store'])->name('ask-mufti.store');
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');
Route::get('/volunteer', [VolunteerController::class, 'index'])->name('volunteer');
Route::post('/volunteer', [VolunteerController::class, 'store'])->name('volunteer.store');
// The Shop is switched off per region (config/countries.php show_shop).
Route::middleware('region.feature:show_shop')->group(function () {
    Route::get('/shop', [ShopController::class, 'index'])->name('shop');
    Route::get('/shop/cart', [ProductCartController::class, 'index'])->name('shop.cart');
    Route::post('/shop/cart/add', [ProductCartController::class, 'add'])->name('shop.cart.add');
    Route::patch('/shop/cart/{id}', [ProductCartController::class, 'update'])->name('shop.cart.update');
    Route::delete('/shop/cart/{id}', [ProductCartController::class, 'remove'])->name('shop.cart.remove');
    Route::get('/shop/checkout', [ShopController::class, 'checkout'])->name('shop.checkout');
    Route::get('/shop/order-complete', [ShopController::class, 'orderComplete'])->name('shop.order-complete');
    Route::get('/shop/{product}', [ShopController::class, 'show'])->name('shop.show');
});
Route::view('/make-a-donation', 'donate.make')->name('donate.make');
Route::get('/appeals/{appeal}', function (\App\Models\Appeal $appeal) {
    abort_unless($appeal->is_active, 404);
    return view('appeals.show', ['appeal' => $appeal]);
})->name('appeals.show');
Route::post('/donate/add', [DonationController::class, 'add'])->name('donate.add');
Route::delete('/donate/remove/{id}', [DonationController::class, 'remove'])->name('donate.remove');
Route::patch('/donate/quantity/{id}', [DonationController::class, 'quantity'])->name('donate.quantity');
Route::get('/address-lookup', function (\Illuminate\Http\Request $request) {
    return response()->json([
        'results' => \App\Support\AddressLookup::search(
            \App\Support\Country::code(),
            (string) $request->query('postcode', '')
        ),
    ]);
})->middleware('throttle:30,1')->name('address.lookup');
Route::get('/address-suggest', function (\Illuminate\Http\Request $request) {
    return response()->json([
        'suggestions' => \App\Support\AddressLookup::suggest(
            \App\Support\Country::code(),
            (string) $request->query('q', '')
        ),
    ]);
})->middleware('throttle:90,1')->name('address.suggest');
Route::get('/donate/checkout', [DonationController::class, 'checkout'])->name('donate.checkout');
Route::post('/donate/checkout', [DonationController::class, 'store'])->name('donate.store');
Route::get('/donate/payment', [DonationController::class, 'payment'])->name('donate.payment');
Route::get('/donate/thank-you', [DonationController::class, 'thankYou'])->name('donate.thank-you');

Route::post('/donate/gocardless/start', [GoCardlessController::class, 'start'])->middleware('throttle:10,1')->name('donate.gocardless.start');
Route::get('/donate/gocardless/return', [GoCardlessController::class, 'handleReturn'])->middleware('throttle:20,1')->name('donate.gocardless.return');
Route::post('/donate/paypal/order', [PayPalController::class, 'donationOrder'])->name('paypal.donation.order');
Route::post('/donate/paypal/capture', [PayPalController::class, 'donationCapture'])->name('paypal.donation.capture');
Route::post('/donate/paypal/subscription/plan', [PayPalController::class, 'subscriptionPlan'])->name('paypal.subscription.plan');
Route::post('/donate/paypal/subscription/record', [PayPalController::class, 'subscriptionRecord'])->name('paypal.subscription.record');
Route::middleware('region.feature:show_shop')->group(function () {
    Route::post('/shop/paypal/order', [PayPalController::class, 'shopOrder'])->name('paypal.shop.order');
    Route::post('/shop/paypal/capture', [PayPalController::class, 'shopCapture'])->name('paypal.shop.capture');
});
// Canada's local project pages — 404 on every other domain (flag: show_local_projects).
Route::middleware('region.feature:show_local_projects')->group(function () {
    Route::view('/youth-leadership-community-development', 'local-project', ['project' => 'youth'])->name('local.youth');
    Route::view('/food-assistance-program', 'local-project', ['project' => 'food'])->name('local.food');
    Route::view('/womens-growth-community-project', 'local-project', ['project' => 'women'])->name('local.women');
});
Route::post('/paypal/webhook', [PayPalController::class, 'webhook'])->name('paypal.webhook');
Route::post('/gocardless/webhook', [GoCardlessController::class, 'webhook'])->name('gocardless.webhook');
$givingRegistered = [];
foreach (config('giving') as $group) {
    foreach (array_merge($group['items'], $group['featured'] ?? []) as $item) {
        if (!empty($item['slug']) && !in_array($item['slug'], $givingRegistered, true)) {
            $givingRegistered[] = $item['slug'];
            Route::view('/give/' . $item['slug'], 'placeholder', [
                'pageTag' => 'Giving',
                'pageTitle' => $item['title'],
                'pageText' => 'Support our ' . $item['title'] . ' programme — this page is being prepared. Thank you for your generosity.',
            ])->name('give.' . $item['slug']);
        }
    }
}

/*
|--------------------------------------------------------------------------
| Donor "My Account" (email sign-in link, no passwords)
|--------------------------------------------------------------------------
*/
Route::prefix('my-account')->name('account.')->group(function () {
    Route::get('login', [DonorAccountController::class, 'showLogin'])->name('login');
    Route::post('login', [DonorAccountController::class, 'sendLink'])->middleware('throttle:6,1')->name('send');
    Route::get('verify/{token}', [DonorAccountController::class, 'verify'])->middleware('throttle:20,1')->name('verify');
    Route::get('/', [DonorAccountController::class, 'index'])->name('index');
    Route::post('subscriptions/{reference}/cancel', [DonorAccountController::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    Route::post('logout', [DonorAccountController::class, 'logout'])->name('logout');
});

/*
|--------------------------------------------------------------------------
| Admin authentication
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        // 5 tries a minute per visitor — stops automated password guessing.
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.attempt');
    });

    Route::post('logout', [AuthController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');

    /*
    |----------------------------------------------------------------------
    | Admin dashboard (authenticated administrators only)
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth', 'admin', 'admin.region'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // Super-admin region context switch (All / GB / US / CA).
        Route::get('region/{code}', function (string $code, \Illuminate\Http\Request $request) {
            $user = \Illuminate\Support\Facades\Auth::user();
            abort_unless($user instanceof \App\Models\User && $user->isSuperAdmin(), 403);

            if ($code === 'all') {
                session()->forget('admin_region');
            } elseif (array_key_exists($code, config('countries.list', []))) {
                session(['admin_region' => $code]);
            }

            // Continue to a requested admin page (e.g. the create page they came from).
            $to = (string) $request->query('to', '');
            if ($to !== '' && str_starts_with($to, url('/admin'))) {
                return redirect($to);
            }

            return redirect()->back();
        })->name('region.switch');

        Route::resource('hero-slides', HeroSlideController::class)
            ->except(['show']);

        Route::resource('appeals', AppealController::class)
            ->except(['show']);

        Route::resource('causes', CauseController::class)
            ->except(['show']);

        Route::resource('projects', ProjectController::class)
            ->except(['show']);

        Route::resource('orphans', AdminOrphanController::class)
            ->except(['show']);

        Route::resource('products', AdminProductController::class)
            ->except(['show']);

        // When Ramadan / Dhul Hijjah start (drives the giving pages and the Direct Debit payment dates).
        Route::get('seasons', [SeasonController::class, 'edit'])->name('seasons.edit');
        Route::put('seasons', [SeasonController::class, 'update'])->name('seasons.update');

        // Donations taken through the website (read + detail + delete + export).
        Route::get('donations', [AdminDonationController::class, 'index'])->name('donations.index');
        Route::get('donations/export', [AdminDonationController::class, 'export'])->name('donations.export');
        Route::get('donations/{donation}', [AdminDonationController::class, 'show'])->name('donations.show');
        Route::post('donations/{donation}/cancel-subscription', [AdminDonationController::class, 'cancelSubscription'])->name('donations.cancel-subscription');
        Route::delete('donations/{donation}', [AdminDonationController::class, 'destroy'])->name('donations.destroy');

        // Shop orders placed through checkout (read + status + delete + export).
        Route::get('orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/export', [AdminOrderController::class, 'export'])->name('orders.export');
        Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
        Route::delete('orders/{order}', [AdminOrderController::class, 'destroy'])->name('orders.destroy');

        Route::resource('hajj-videos', HajjVideoController::class)
            ->except(['show']);

        // "Steps of Hajj" video gallery — an open list, add/edit/delete as
        // many videos as needed.
        Route::resource('hajj-step-videos', HajjStepVideoController::class)
            ->except(['show']);

        // Per-page hero videos — an admin picks a Giving page and sets/uploads a
        // video that overrides the built-in default. Keyed by page slug, not an
        // id, so "edit" works before a row exists.
        Route::get('page-videos', [PageVideoController::class, 'index'])->name('page-videos.index');
        Route::get('page-videos/create', [PageVideoController::class, 'create'])->name('page-videos.create');
        Route::post('page-videos', [PageVideoController::class, 'store'])->name('page-videos.store');
        Route::get('page-videos/{pageKey}/edit', [PageVideoController::class, 'edit'])->name('page-videos.edit');
        Route::put('page-videos/{pageKey}', [PageVideoController::class, 'update'])->name('page-videos.update');
        Route::delete('page-videos/{pageKey}', [PageVideoController::class, 'destroy'])->name('page-videos.destroy');

        // Per-page hero banners — an admin picks a Giving page and uploads a
        // photo (auto-resized) that overrides the built-in hero background.
        // Same page-keyed-by-route-name pattern as page-videos above.
        Route::get('page-heroes', [PageHeroController::class, 'index'])->name('page-heroes.index');
        Route::get('page-heroes/create', [PageHeroController::class, 'create'])->name('page-heroes.create');
        Route::post('page-heroes', [PageHeroController::class, 'store'])->name('page-heroes.store');
        Route::get('page-heroes/{pageKey}/edit', [PageHeroController::class, 'edit'])->name('page-heroes.edit');
        Route::put('page-heroes/{pageKey}', [PageHeroController::class, 'update'])->name('page-heroes.update');
        Route::delete('page-heroes/{pageKey}', [PageHeroController::class, 'destroy'])->name('page-heroes.destroy');

        // Hajj 2027 registrations submitted through the public form (read + delete + export).
        Route::get('hajj-registrations', [AdminHajjRegistrationController::class, 'index'])->name('hajj-registrations.index');
        Route::get('hajj-registrations/export', [AdminHajjRegistrationController::class, 'export'])->name('hajj-registrations.export');
        Route::delete('hajj-registrations/{registration}', [AdminHajjRegistrationController::class, 'destroy'])->name('hajj-registrations.destroy');

        // Ask a Mufti questions submitted through the public form (read + delete + export).
        Route::get('mufti-questions', [\App\Http\Controllers\Admin\MuftiQuestionController::class, 'index'])->name('mufti-questions.index');
        Route::get('mufti-questions/export', [\App\Http\Controllers\Admin\MuftiQuestionController::class, 'export'])->name('mufti-questions.export');
        Route::get('mufti-questions/{muftiQuestion}', [\App\Http\Controllers\Admin\MuftiQuestionController::class, 'show'])->name('mufti-questions.show');
        Route::post('mufti-questions/{muftiQuestion}/reply', [\App\Http\Controllers\Admin\MuftiQuestionController::class, 'reply'])->name('mufti-questions.reply');
        Route::delete('mufti-questions/{muftiQuestion}', [\App\Http\Controllers\Admin\MuftiQuestionController::class, 'destroy'])->name('mufti-questions.destroy');

        // Volunteer sign-ups submitted through the public form (read + delete + export).
        Route::get('volunteers', [AdminVolunteerController::class, 'index'])->name('volunteers.index');
        Route::get('volunteers/export', [AdminVolunteerController::class, 'export'])->name('volunteers.export');
        Route::delete('volunteers/{volunteer}', [AdminVolunteerController::class, 'destroy'])->name('volunteers.destroy');

        // Job applications submitted through the Careers page form (read + delete).
        Route::get('job-applications', [AdminJobApplicationController::class, 'index'])->name('job-applications.index');
        Route::delete('job-applications/{jobApplication}', [AdminJobApplicationController::class, 'destroy'])->name('job-applications.destroy');

        Route::resource('community-videos', CommunityVideoController::class)
            ->except(['show']);

        Route::resource('annual-reports', AdminAnnualReportController::class)
            ->except(['show']);

        Route::resource('news', NewsPostController::class)
            ->parameters(['news' => 'news'])
            ->except(['show']);

        // Admin-user management — super admins only.
        Route::resource('users', \App\Http\Controllers\Admin\UserController::class)
            ->middleware('super')
            ->except(['show']);
    });
});
