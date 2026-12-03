<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\RapportsRh\Http\RapportsRhController;

// Chargé dans le groupe du noyau : préfixe /extensions/rapports-rh, noms bundle.rapports-rh.*, middlewares web, auth et bundle.
// Le middleware ne vérifie que « droit détenu quelque part » : le périmètre par magasin est revérifié dans `Rapports`
// (rapport hors périmètre ou inconnu : 404 identique ; droit manquant dans le magasin : 403).
Route::get('/', [RapportsRhController::class, 'index'])->middleware('permission:rapports_rh.view')->name('index');
Route::get('/nouveau/{type}', [RapportsRhController::class, 'create'])->middleware('permission:rapports_rh.create')->whereIn('type', ['embauche', 'demission'])->name('create');
Route::post('/', [RapportsRhController::class, 'store'])->middleware('permission:rapports_rh.create')->name('store');
Route::get('/{rapport}', [RapportsRhController::class, 'show'])->middleware('permission:rapports_rh.view')->whereNumber('rapport')->name('show');
Route::get('/{rapport}/modifier', [RapportsRhController::class, 'edit'])->middleware('permission:rapports_rh.update')->whereNumber('rapport')->name('edit');
Route::post('/{rapport}/modifier', [RapportsRhController::class, 'update'])->middleware('permission:rapports_rh.update')->whereNumber('rapport')->name('update');
Route::post('/{rapport}/supprimer', [RapportsRhController::class, 'destroy'])->middleware('permission:rapports_rh.delete')->whereNumber('rapport')->name('destroy');
