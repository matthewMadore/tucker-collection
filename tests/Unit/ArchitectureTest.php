<?php

declare(strict_types=1);

use App\Http\Controllers\ArtPieceController;
use App\Http\Controllers\ArtPieceImageController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\StatsController;

/*
 * Rules for the whole codebase, checked on every test run.
 *
 * Skipped on purpose:
 * - The Laravel preset's "controllers only have the seven resource
 *   methods" rule, for the five controllers with named actions (ship,
 *   refund, rotate, ...): splitting each into its own one-method
 *   controller would be ceremony, not safety.
 * - The strict preset's "no protected methods" and "no abstract
 *   classes": Laravel itself needs them (a model's protected casts(),
 *   #[Scope] methods, the base Controller).
 */

/*
 * No dd()/dump()/var_dump left behind, no eval, no md5/sha1 for security,
 * no shell calls, and the like.
 */
arch('plain PHP and security')->preset()->php();
arch()->preset()->security();

/*
 * Laravel's conventions: requests end in Request and extend FormRequest,
 * mail is queued, env() only in config, models only in App\Models, ...
 */
arch('Laravel conventions')->preset()->laravel()->ignoring([
    ArtPieceController::class,
    ArtPieceImageController::class,
    CheckoutController::class,
    SalesController::class,
    StatsController::class,
]);

arch('strict types and strict comparisons everywhere')
    ->expect('App')
    ->toUseStrictTypes()
    ->toUseStrictEquality();

/*
 * Classes are closed to extension unless designed for it (Pint's
 * final_class rule adds the keyword; this keeps it that way).
 */
arch('classes are final')
    ->expect('App')
    ->classes()
    ->toBeFinal()
    ->ignoring(Controller::class);

arch('no sleeping in request code')
    ->expect(['sleep', 'usleep'])
    ->not->toBeUsed();
