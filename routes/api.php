<?php

use App\Http\Controllers\user;
use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AbonnementController;
use Modules\Cotisation\Http\Controllers\OnlinePaymentController;

Route::post('/login', [user::class,'login']);
Route::post('/logout', [user::class,'logout']);
Route::put('/update', [user::class,'update']);

Route::match(['get', 'post'], '/paiement-en-ligne/webhook', [OnlinePaymentController::class, 'webhook'])->name('online-payment.webhook');
Route::match(['get', 'post'], '/abonnements/webhook', [AbonnementController::class, 'webhook'])->name('abonnements.webhook');
