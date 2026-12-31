<?php
/**
 * This file is part of webman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

use app\web\controller\AccountController;
use app\web\controller\HomeController;
use support\Request;
use Webman\Route;

// Admin SPA route
Route::any('/admin[/{path:.*}]', function () {
    return response()->file(public_path() . '/admin/index.html');
});

// Web front routes
Route::get('/', [HomeController::class, 'index']);
Route::get('/discuss', [HomeController::class, 'discuss']);
Route::post('/discuss/create', [HomeController::class, 'createDiscuss']);
Route::get('/category/{id}', [HomeController::class, 'category']);
Route::get('/post/{id}', [HomeController::class, 'post']);
Route::post('/post/{id}/like', [HomeController::class, 'toggleLike']);
Route::post('/post/{id}/favorite', [HomeController::class, 'toggleFavorite']);
Route::post('/post/{id}/vote', [HomeController::class, 'vote']);
Route::post('/post/{id}/comment', [HomeController::class, 'publishComment']);
Route::post('/post/{postId}/comment/{commentId}/like', [HomeController::class, 'toggleCommentLike']);
Route::get('/author/{id}', [HomeController::class, 'author']);
Route::get('/agreement/{id}', [HomeController::class, 'agreement']);

Route::get('/account/login', [AccountController::class, 'loginForm']);
Route::post('/account/login', [AccountController::class, 'login']);
Route::get('/account/register', [AccountController::class, 'registerForm']);
Route::post('/account/register', [AccountController::class, 'register']);
Route::post('/account/email-code', [AccountController::class, 'sendEmailCode']);
Route::get('/account/logout', [AccountController::class, 'logout']);
Route::get('/account', [AccountController::class, 'dashboard']);
Route::get('/account/profile', [AccountController::class, 'profile']);
Route::get('/account/comments', [AccountController::class, 'comments']);
Route::get('/account/favorites', [AccountController::class, 'favorites']);
Route::get('/account/messages', [AccountController::class, 'messages']);
Route::get('/account/messages/{id}/visit', [AccountController::class, 'visitMessage']);
Route::get('/account/activity/{id}', [AccountController::class, 'activityDetail']);
Route::post('/account/messages/read-all', [AccountController::class, 'markAllMessagesRead']);
Route::post('/account/profile', [AccountController::class, 'saveProfile']);
Route::get('/account/post/create', [AccountController::class, 'createPostForm']);
Route::post('/account/post/create', [AccountController::class, 'createPost']);
Route::post('/account/post/{id}/delete', [AccountController::class, 'deletePost']);
Route::get('/AlibabaCloud/credential', [\app\common\controller\AlibabaCloud::class, 'credential']);

// Fallback route
Route::fallback(function (Request $request) {
    $installLock = base_path() . '/install.lock';

    if (!file_exists($installLock)) {
        return redirect('/install/index');
    }

    return response('404 Not Found', 404);
});
