<?php

use App\Models\User;
use App\Support\FinancePassword;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_create_request_module_tables.php'))->up();
    (require database_path('migrations/2026_11_24_100000_create_purchase_files.php'))->up();
    (require database_path('migrations/2026_11_25_090000_create_gl_recurring_payments_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    createLegacyHomeSchema();
    createMasterDataSchema();
    createFinanceUser('Mai', 'correct horse');
});

it('sends guests to the sign-in page', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get('/home')->assertRedirect(route('login'));
    $this->get('/chart')->assertRedirect(route('login'));
});

it('shows the sign-in form with a username and a password', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('name="username"', false)
        ->assertSee('name="password"', false)
        ->assertDontSee('two-factor');
});

it('signs in with the account of the Windows program and logs it', function () {
    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse'])
        ->assertRedirect('/home');

    $this->assertAuthenticated();

    expect(DB::table('log')->where('title', 'LOGIN')->where('user', 'Mai')->exists())->toBeTrue();

    $this->get('/home')->assertOk()->assertSee('Mai')->assertSee('Head Office');
});

it('refuses a wrong password, an unknown user and a different letter case', function (string $username, string $password) {
    $this->post('/login', ['username' => $username, 'password' => $password])
        ->assertSessionHasErrors('username');

    $this->assertGuest();
})->with([
    'wrong password' => ['Mai', 'wrong'],
    'unknown user' => ['Nobody', 'correct horse'],
    'other letter case' => ['mai', 'correct horse'],
]);

it('writes nothing to the user table when signing in', function () {
    $before = DB::table('user')->first();

    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);

    expect(DB::table('user')->first())->toEqual($before)
        ->and(User::query()->first()->getRememberTokenName())->toBe('');
});

it('opens every screen of the navigation for a signed-in user', function () {
    $this->actingAs(User::query()->firstOrFail());

    // The old approval screen, the salary split and the old donor report lead to the screen that took their place.
    $leadElsewhere = ['approval', 'salaries', 'rdonor'];

    foreach (collect(config('navigation.groups'))->flatten() as $screen) {
        $response = $this->get(route(Navigation::routeName($screen)));
        in_array($screen, $leadElsewhere, true) ? $response->assertRedirect() : $response->assertOk();
    }

    $this->get('/screens/unknown')->assertNotFound();
});

it('gives every screen of the navigation its own readable address', function () {
    $slugs = collect(Navigation::slugs());

    expect(array_keys(config('navigation.paths')))->toEqualCanonicalizing($slugs->all())
        ->and($slugs->map(fn (string $slug) => Navigation::path($slug))->duplicates())->toBeEmpty();
});

it('moves the old screens addresses to the readable ones', function () {
    $this->actingAs(User::query()->firstOrFail());

    $this->get('/screens/tb')->assertStatus(301)->assertRedirect(route('reports.trial-balance'));
    $this->get('/screens/vouchers?voucher=CRV-2026-0001')->assertStatus(301)->assertRedirect(route('entries.vouchers', ['voucher' => 'CRV-2026-0001']));
    $this->get('/screens/vouchers/new')->assertStatus(301)->assertRedirect(route('entries.vouchers.create'));
    $this->get('/screens/vouchers/CRV-2026-0001/print')->assertStatus(301)->assertRedirect(route('entries.vouchers.print', ['voucher' => 'CRV-2026-0001']));
});

it('switches the interface to Arabic with a right to left page', function () {
    $this->from('/login')->post('/locale', ['locale' => 'ar'])->assertRedirect('/login');

    $this->get('/login')->assertSee('dir="rtl"', false)->assertSee('اسم المستخدم');
});

it('keeps a person\'s language for their next sign-in, from another browser too', function () {
    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);
    $this->from('/home')->post('/locale', ['locale' => 'ar'])->assertRedirect('/home');
    $this->post('/logout');

    // A fresh browser: no session, no language chosen on the sign-in page.
    $this->flushSession();
    app('auth')->forgetGuards();
    app()->setLocale('en'); // a new process starts from the default; in tests the app is shared
    $this->get('/login')->assertSee('dir="ltr"', false);

    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse'])->assertRedirect('/home');
    $this->get('/home')->assertSee('dir="rtl"', false);

    expect(DB::table('web_user_preferences')->where('key', 'locale')->pluck('value')->all())->toBe(['ar']);
});

it('saves the language picked on the sign-in page when the person has none saved, and lets a saved one win', function () {
    $this->from('/login')->post('/locale', ['locale' => 'ar']);
    expect(DB::table('web_user_preferences')->count())->toBe(0);

    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);
    expect(DB::table('web_user_preferences')->where('key', 'locale')->value('value'))->toBe('ar');

    $this->post('/logout');
    $this->flushSession();
    app('auth')->forgetGuards();
    app()->setLocale('en'); // a new process starts from the default; in tests the app is shared
    $this->from('/login')->post('/locale', ['locale' => 'en']);
    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);

    $this->get('/home')->assertSee('dir="rtl"', false);
});

it('signs out', function () {
    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

it('sends browser hardening headers', function () {
    $this->get('/login')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeaderMissing('X-Powered-By');
});

it('refuses an inactive account even with the right password', function (?int $state) {
    DB::table('user')->insert([
        'Username' => 'Old',
        'Password' => FinancePassword::make('secret pass'),
        'Role' => 1,
        'State' => $state,
    ]);

    $this->post('/login', ['username' => 'Old', 'password' => 'secret pass'])
        ->assertSessionHasErrors('username');

    $this->assertGuest();
})->with([
    'state 0' => [0],
    'state 2' => [2],
]);

it('answers the same for a wrong password, an unknown user and an inactive account', function () {
    DB::table('user')->insert([
        'Username' => 'Old',
        'Password' => FinancePassword::make('secret pass'),
        'Role' => 1,
        'State' => 0,
    ]);

    $messages = collect([
        ['Mai', 'wrong'],
        ['Nobody', 'correct horse'],
        ['Old', 'secret pass'],
    ])->map(function (array $credentials) {
        $response = $this->post('/login', ['username' => $credentials[0], 'password' => $credentials[1]]);

        return json_encode($response->baseResponse->getSession()->get('errors'));
    });

    expect($messages->unique()->count())->toBe(1);
});

it('keeps the password hash format when signing in', function () {
    $before = DB::table('user')->value('Password');

    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse']);

    expect(DB::table('user')->value('Password'))->toBe($before);
});

it('throttles repeated failed sign-ins', function () {
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['username' => 'Mai', 'password' => 'wrong']);
    }

    $this->post('/login', ['username' => 'Mai', 'password' => 'correct horse'])
        ->assertStatus(429);

    $this->assertGuest();
});
