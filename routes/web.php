<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [JobController::class, 'index'])->name('jobs.index');
Route::get('/jobs/poll', [JobController::class, 'poll'])->name('jobs.poll');
Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
Route::get('/jobs/{job}', [JobController::class, 'show'])->name('jobs.show');
Route::post('/jobs/{job}/approve', [JobController::class, 'approve'])->name('jobs.approve');
Route::post('/jobs/{job}/express', [JobController::class, 'toggleExpress'])->name('jobs.express');
Route::post('/jobs/{job}/send-back', [JobController::class, 'sendBack'])->name('jobs.send-back');
Route::post('/jobs/{job}/retry', [JobController::class, 'retry'])->name('jobs.retry');
Route::post('/jobs/{job}/duplicate', [JobController::class, 'duplicate'])->name('jobs.duplicate');
Route::patch('/jobs/{job}/prompt', [JobController::class, 'updatePrompt'])->name('jobs.prompt');
Route::post('/jobs/{job}/reference', [JobController::class, 'saveReference'])->name('jobs.reference.save');
Route::post('/jobs/{job}/reference/transcribe', [JobController::class, 'transcribeReference'])->name('jobs.reference.transcribe');
Route::delete('/jobs/{job}/reference/video', [JobController::class, 'removeReferenceVideo'])->name('jobs.reference.remove');
Route::delete('/jobs/{job}', [JobController::class, 'destroy'])->name('jobs.destroy');
Route::get('/jobs/{job}/captions.srt', [JobController::class, 'captions'])->name('jobs.captions');
Route::post('/jobs/{job}/voiceover', [JobController::class, 'uploadVoiceover'])->name('jobs.voiceover.upload');
Route::delete('/jobs/{job}/voiceover', [JobController::class, 'removeVoiceover'])->name('jobs.voiceover.remove');

Route::post('/jobs/{job}/scenes/{scene}/comment', [JobController::class, 'addComment'])->name('jobs.scenes.comment');
Route::patch('/jobs/{job}/scenes/{scene}', [JobController::class, 'updateScene'])->name('jobs.scenes.update');
Route::post('/jobs/{job}/scenes/{scene}/approve', [JobController::class, 'toggleSceneApproval'])->name('jobs.scenes.approve');
Route::post('/jobs/{job}/chapters/{chapter}/approve', [JobController::class, 'toggleChapterApproval'])->name('jobs.chapters.approve');

Route::get('/jobs/{job}/media/{folder}/{filename}', [JobController::class, 'media'])->name('jobs.media');
Route::get('/jobs/{job}/files/{filename}', [JobController::class, 'rootFile'])->name('jobs.file');
Route::get('/jobs/{job}/exports/{platform}/download', [JobController::class, 'downloadExport'])->name('jobs.exports.download');

Route::get('/ideas', [IdeaController::class, 'index'])->name('ideas.index');
Route::post('/ideas', [IdeaController::class, 'store'])->name('ideas.store');
Route::post('/ideas/{idea}/promote', [IdeaController::class, 'promote'])->name('ideas.promote');

Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

Route::get('/health', [HealthController::class, 'index'])->name('health.index');
Route::post('/health/recover', [HealthController::class, 'recover'])->name('health.recover');
Route::post('/health/backup', [HealthController::class, 'backup'])->name('health.backup');

Route::get('img', [ImageController::class, 'ImageGenerator']);
