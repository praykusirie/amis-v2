<?php

use App\Modules\Assessment\Http\Controllers\ClassCommentController;
use App\Modules\Assessment\Http\Controllers\CommentRuleController;
use App\Modules\Assessment\Http\Controllers\CpaController;
use App\Modules\Assessment\Http\Controllers\GradeScaleController;
use App\Modules\Assessment\Http\Controllers\MarkController;
use App\Modules\Assessment\Http\Controllers\RatingScaleController;
use App\Modules\Assessment\Http\Controllers\ResultCorrectionController;
use App\Modules\Assessment\Http\Controllers\ResultReleaseController;
use App\Modules\Assessment\Http\Controllers\SchemeController;
use App\Modules\Assessment\Http\Controllers\SkillController;
use App\Modules\Assessment\Http\Controllers\SubjectCommentController;
use App\Modules\Assessment\Http\Controllers\TermSchemeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('assessment')->name('assessment.')->group(function () {
    Route::get('schemes', [SchemeController::class, 'index'])->name('schemes.index');
    Route::get('schemes/create', [SchemeController::class, 'create'])->name('schemes.create');
    Route::post('schemes', [SchemeController::class, 'store'])->name('schemes.store');
    Route::get('schemes/{scheme}/versions/create', [SchemeController::class, 'createVersion'])->name('schemes.versions.create');
    Route::post('schemes/{scheme}/versions', [SchemeController::class, 'storeVersion'])->name('schemes.versions.store');

    Route::get('grade-scales', [GradeScaleController::class, 'index'])->name('grade-scales.index');
    Route::get('grade-scales/create', [GradeScaleController::class, 'create'])->name('grade-scales.create');
    Route::post('grade-scales', [GradeScaleController::class, 'store'])->name('grade-scales.store');

    Route::get('rating-scales', [RatingScaleController::class, 'index'])->name('rating-scales.index');
    Route::get('rating-scales/create', [RatingScaleController::class, 'create'])->name('rating-scales.create');
    Route::post('rating-scales', [RatingScaleController::class, 'store'])->name('rating-scales.store');

    Route::get('term-schemes', [TermSchemeController::class, 'index'])->name('term-schemes.index');
    Route::post('term-schemes', [TermSchemeController::class, 'store'])->name('term-schemes.store');
    Route::post('term-schemes/defaults', [TermSchemeController::class, 'storeDefault'])->name('term-schemes.defaults.store');

    Route::get('releases', [ResultReleaseController::class, 'index'])->name('releases.index');
    Route::post('releases', [ResultReleaseController::class, 'store'])->middleware('throttle:30,1')->name('releases.store');
    Route::post('releases/{release}/retry', [ResultReleaseController::class, 'retry'])->middleware('throttle:30,1')->name('releases.retry');
    Route::post('releases/{release}/withdraw', [ResultReleaseController::class, 'withdraw'])->middleware('throttle:30,1')->name('releases.withdraw');

    // Comment rules are switched off, never deleted: there is no destroy route.
    Route::get('comment-rules', [CommentRuleController::class, 'index'])->name('comment-rules.index');
    Route::post('comment-rules', [CommentRuleController::class, 'store'])->middleware('throttle:30,1')->name('comment-rules.store');
    Route::put('comment-rules/{rule}', [CommentRuleController::class, 'update'])->middleware('throttle:30,1')->name('comment-rules.update');

    Route::get('comments/class', [ClassCommentController::class, 'index'])->name('class-comments.index');
    Route::post('comments/class', [ClassCommentController::class, 'store'])->middleware('throttle:60,1')->name('class-comments.store');
    Route::post('comments/class/suggest', [ClassCommentController::class, 'suggest'])->middleware('throttle:30,1')->name('class-comments.suggest');
    Route::get('comments/subject', [SubjectCommentController::class, 'index'])->name('subject-comments.index');
    Route::post('comments/subject', [SubjectCommentController::class, 'store'])->middleware('throttle:60,1')->name('subject-comments.store');
    Route::post('comments/subject/suggest', [SubjectCommentController::class, 'suggest'])->middleware('throttle:30,1')->name('subject-comments.suggest');

    Route::get('corrections', [ResultCorrectionController::class, 'index'])->name('corrections.index');
    Route::post('corrections', [ResultCorrectionController::class, 'store'])->middleware('throttle:60,1')->name('corrections.store');

    Route::get('marks', [MarkController::class, 'index'])->name('marks.index');
    Route::get('absences', [MarkController::class, 'absences'])->name('absences.index');
    Route::post('marks', [MarkController::class, 'store'])->middleware('throttle:120,1')->name('marks.store');
    Route::post('marks/absence', [MarkController::class, 'absence'])->middleware('throttle:60,1')->name('marks.absence');
    Route::get('cpa', [CpaController::class, 'index'])->name('cpa.index');
    Route::post('cpa', [CpaController::class, 'store'])->middleware('throttle:120,1')->name('cpa.store');
    Route::post('cpa/clear', [CpaController::class, 'clear'])->middleware('throttle:30,1')->name('cpa.clear');
    Route::get('skills', [SkillController::class, 'index'])->name('skills.index');
    Route::post('skills', [SkillController::class, 'store'])->middleware('throttle:120,1')->name('skills.store');
    Route::post('skills/clear', [SkillController::class, 'clear'])->middleware('throttle:30,1')->name('skills.clear');
    Route::post('marks/clear', [MarkController::class, 'clear'])->middleware('throttle:30,1')->name('marks.clear');
});
