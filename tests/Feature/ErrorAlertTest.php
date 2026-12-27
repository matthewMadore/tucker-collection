<?php

declare(strict_types=1);

use App\Mail\ErrorAlert;
use App\Models\User;
use App\Services\ErrorAlerts;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Mail::fake();
    // A page that breaks, the way a bug would.
    Route::get('/broken-page', fn () => throw new RuntimeException('Disk full while saving.'));
});

test('an unexpected error emails every admin what broke and where, without the query string', function () {
    $admins = User::factory()->count(2)->create();

    $this->get('/broken-page?signature=secret-value')->assertServerError();

    Mail::assertSent(ErrorAlert::class, fn (ErrorAlert $mail) => $mail->hasTo($admins[0]->email)
        && $mail->hasTo($admins[1]->email)
        && $mail->errorType === 'RuntimeException'
        && $mail->errorMessage === 'Disk full while saving.'
        && $mail->where === 'GET /broken-page'
        && $mail->logFile === 'laravel-'.now()->toDateString().'.log');
    (new ErrorAlert('RuntimeException', 'Disk full while saving.', 'GET /broken-page', 'laravel.log'))
        ->assertDontSeeInHtml('secret-value');
});

test('the same error emails only once an hour', function () {
    User::factory()->create();

    $this->get('/broken-page')->assertServerError();
    $this->get('/broken-page')->assertServerError();
    Mail::assertSentCount(1);

    $this->travel(61)->minutes();
    $this->get('/broken-page')->assertServerError();
    Mail::assertSentCount(2);
});

test('ordinary errors like a missing page or a bad form send nothing', function () {
    User::factory()->create();

    $this->get('/no-such-page')->assertNotFound();
    $this->post(route('contact.store'), [])->assertSessionHasErrors();

    Mail::assertNothingSent();
});

test('if the alert email fails, the visitor still gets the error page and it is logged', function () {
    User::factory()->create();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Mail server down.'));
    Log::spy();

    $this->get('/broken-page')->assertServerError();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'Could not send the error alert email.')->once();
});

test('an error outside a page, in a scheduled job, says so', function () {
    User::factory()->create();

    app(ErrorAlerts::class)->send(new RuntimeException('Queue worker crashed.'));

    Mail::assertSent(ErrorAlert::class, fn (ErrorAlert $mail) => $mail->where === 'a scheduled job or command');
});
