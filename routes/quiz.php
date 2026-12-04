<?php

use App\Modules\Identity\Http\DevelopmentOnly;
use App\Modules\Identity\Http\RequireActiveSession;
use App\Modules\QuestionBank\Http\CategoryController;
use App\Modules\QuestionBank\Http\QuestionController;
use App\Modules\Quiz\Http\QuizController;
use Illuminate\Support\Facades\Route;

Route::middleware([DevelopmentOnly::class, 'auth', RequireActiveSession::class])->group(function () {
    Route::get('/question-bank', [QuestionController::class, 'index']);
    Route::get('/question-bank/categories', [CategoryController::class, 'index']);
    Route::post('/question-bank/categories', [CategoryController::class, 'store']);
    Route::patch('/question-bank/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category');
    Route::post('/question-bank/images', [QuestionController::class, 'uploadImage'])->middleware('throttle:10,1');
    Route::get('/question-bank/images/{file}', [QuestionController::class, 'image'])->whereNumber('file');
    Route::post('/question-bank/import', [QuestionController::class, 'import'])->middleware('throttle:5,1');
    Route::post('/question-bank', [QuestionController::class, 'store']);
    Route::get('/question-bank/{question}', [QuestionController::class, 'show'])->whereNumber('question');
    Route::patch('/question-bank/{question}', [QuestionController::class, 'update'])->whereNumber('question');
    Route::post('/question-bank/{question}/retire', [QuestionController::class, 'retire'])->whereNumber('question');
    Route::get('/quiz/exams', [QuizController::class, 'exams']);
    Route::post('/quiz/exams', [QuizController::class, 'publish']);
    Route::patch('/quiz/exams/{exam}', [QuizController::class, 'publish'])->whereNumber('exam');
    Route::get('/quiz/exams/{exam}', [QuizController::class, 'preview'])->whereNumber('exam');
    Route::post('/quiz/exams/attempts/{attempt}/retake', [QuizController::class, 'retake'])->whereNumber('attempt');
    Route::post('/quiz/exams/attempts/{attempt}/release', [QuizController::class, 'release'])->whereNumber('attempt');
    Route::get('/quiz', [QuizController::class, 'home']);
    Route::post('/quiz/start', [QuizController::class, 'start'])->middleware('throttle:30,1');
    Route::get('/quiz/attempts/{attempt}', [QuizController::class, 'show'])->whereNumber('attempt');
    Route::get('/quiz/attempts/{attempt}/images/{question}', [QuizController::class, 'image'])->whereNumber('attempt')->whereNumber('question');
    Route::patch('/quiz/attempts/{attempt}/answer', [QuizController::class, 'save'])->whereNumber('attempt')->middleware('throttle:180,1');
    Route::post('/quiz/attempts/{attempt}/submit', [QuizController::class, 'submit'])->whereNumber('attempt');
});
