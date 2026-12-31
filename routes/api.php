<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Wob\Identity\Presentation\Http\Controller\AuthController;
use Wob\Identity\Presentation\Http\Middleware\ResolveDomainUser;
use Wob\Library\Presentation\Http\Controller\BundleController;
use Wob\Library\Presentation\Http\Controller\ChapterController;
use Wob\Library\Presentation\Http\Controller\LevelController;
use Wob\Library\Presentation\Http\Controller\AssetController;
use Wob\Library\Presentation\Http\Controller\StoryController;
use Wob\Media\Presentation\Http\Controller\MediaController;
use Wob\Progress\Presentation\Http\Controller\ProgressController;
use Wob\Achievements\Presentation\Http\Controller\AwardController;
use Wob\Publishing\Presentation\Http\Controller\CatalogController;
use Wob\Publishing\Presentation\Http\Controller\ForkController;
use Wob\Publishing\Presentation\Http\Controller\LinkController;
use Wob\Publishing\Presentation\Http\Controller\RecordController;
use Wob\Publishing\Presentation\Http\Controller\ReleaseController;
use Wob\Publishing\Presentation\Http\Controller\SlotController;
use Wob\Publishing\Presentation\Http\Controller\VoteController;

/*
 * Signing in is the only thing that happens without a session.
 *
 * Content addressed by hash was public in the first draft, on the grounds that a
 * hash names one exact set of bytes and so cannot return the wrong version. True,
 * but beside the point: the fingerprint is thirty-two bits, which is walkable in
 * an afternoon, and every unpublished draft in the database sits behind one. So
 * it needs a session and returns only what the caller owns.
 *
 * This gets to be genuinely public once releases exist — a released story is
 * meant to be played by strangers, and that is the thing worth caching forever.
 */

Route::post("auth/google", [AuthController::class, "google"])->middleware("throttle:sign-in");

// Вход без Google. Отвечает 404 везде, кроме локальной разработки с явно
// включённым WOB_DEV_LOGIN — см. AuthController::dev.
Route::post("auth/dev", [AuthController::class, "dev"]);

// The catalogue is open, and trimmed for whoever is looking. A signed-out
// visitor gets the first canonical story with one playable level in it, and
// in full the stories the site's owner has opened to guests; the rest of the
// content is not sent, so there is nothing in the browser to unlock. This is the only content route that does not require a session,
// because it is the one that has to work before there is one.
Route::get("catalog", [CatalogController::class, "index"]);
Route::get("catalog/{storyId}", [CatalogController::class, "play"]);
// Уровень целиком — когда его открывают. История приезжает без сущностей:
// игроку перед картой нужны имена и хеши, а не полтора мегабайта уровней,
// из которых он откроет один.
Route::get("catalog/{storyId}/levels/{levelId}", [CatalogController::class, "level"]);

// Один уровень по ссылке — без входа, и гость получает ровно его: ни карты, ни
// соседей. Витрину гостя это не расширяет: код случайный, и выдаёт его только
// вошедший (см. ниже), так что собрать адрес из присланной карты нельзя.
Route::get("links/{code}", [LinkController::class, "show"]);

// Байты файла — открыты, как и витрина, и по той же причине: выпущенную
// историю играют посторонние, а состоит она из своих картинок и звуков.
// Отдельно от этого автор решил, что чужие файлы можно брать и использовать, и
// что за использование создавшему потом будет вознаграждение, — а файл, который
// умеет открыть только заливший, взять нельзя.
//
// Закрытым остаётся список, а не файл: «что у меня есть» и «дай этот файл» —
// разные вопросы, и ид по-прежнему единственный вход.
//
// Без сессии вовсе. Ответ кешируется для всех, и кука сессии в нём досталась бы
// чужому из общего кеша; а история из сотен картинок заводила бы гостю по строке
// в таблице сессий на каждую.
Route::get("media/{id}", [MediaController::class, "show"])->withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    PreventRequestForgery::class,
]);

Route::middleware(ResolveDomainUser::class)->group(static function (): void {
    Route::get("auth/me", [AuthController::class, "me"]);
    Route::post("auth/logout", [AuthController::class, "signOut"]);

    // Covers and intros. Uploaded once, then referred to by id from a story,
    // a chapter or a level — the bytes never travel inside a bundle, which is
    // the entire reason this exists: a library export is a document, and a
    // sixty-megabyte video base64ed into it is not.
    Route::post("media", [MediaController::class, "upload"])->middleware("throttle:upload");
    Route::get("media", [MediaController::class, "index"]);

    // The author's shelf of reusable pieces. Owned by them, not by any one
    // story, and shared across everything they make.
    Route::get("assets", [AssetController::class, "index"]);
    Route::post("assets", [AssetController::class, "store"]);
    // Ни правки, ни удаления: уровень называет ассет, а не копирует его, и
    // ссылка цела лишь пока названное не меняется. Улучшить ассет — значит
    // выпустить новый; старый уходит из моды, но остаётся разрешимым.
    Route::post("assets/{assetId}/retire", [AssetController::class, "retire"]);

    Route::get("library", [StoryController::class, "shelf"]);

    // Files. Import is how a library that has lived in localStorage since the
    // beginning moves into an account, so it comes before releases or records.
    Route::get("library/export", [BundleController::class, "exportLibrary"]);
    Route::post("library/import", [BundleController::class, "import"])->middleware("throttle:import");

    Route::post("stories", [StoryController::class, "create"]);
    Route::get("stories/{storyId}", [StoryController::class, "show"]);
    Route::patch("stories/{storyId}", [StoryController::class, "update"]);

    Route::delete("stories/{storyId}", [StoryController::class, "destroy"]);

    Route::get("stories/{storyId}/export", [BundleController::class, "exportStory"]);

    Route::post("stories/{storyId}/chapters", [ChapterController::class, "create"]);
    Route::put("stories/{storyId}/chapters/{chapterId}/map", [ChapterController::class, "saveMap"]);

    /*
     * Мелкие правки карты: по одной на каждое движение руки.
     *
     * Соседний map выше отправляет карту целиком, и это неверная единица
     * записи: подвинул одну точку — уехал весь набор, так что две правки в
     * одной главе всегда спорили, даже если касались разных мест. Спор разнимали
     * номером версии, а номер приходилось угадывать клиенту.
     *
     * Эти четыре ничего не угадывают и ни с чем не спорят: разные точки не
     * пересекаются, одна и та же сходится к последней правке.
     */
    Route::patch("stories/{storyId}/chapters/{chapterId}", [ChapterController::class, "describe"]);
    // Картинка главы на доске — отдельно от самой главы: это другой жест, и
    // слитые в один запрос они стирали бы друг друга.
    Route::patch("stories/{storyId}/chapters/{chapterId}/icon", [ChapterController::class, "icon"]);
    Route::patch("stories/{storyId}/chapters/{chapterId}/nodes/{nodeId}", [ChapterController::class, "editNode"]);
    Route::post("stories/{storyId}/links", [ChapterController::class, "link"]);
    // Концы связи в адресе, а не в теле: тело у DELETE переживает не всякий
    // прокси и не всякий клиент, и терять его молча — худший из исходов.
    Route::delete("stories/{storyId}/links/{from}/{to}", [ChapterController::class, "unlink"]);
    Route::delete("stories/{storyId}/chapters/{chapterId}", [ChapterController::class, "destroy"]);

    Route::post("stories/{storyId}/levels", [LevelController::class, "create"]);
    Route::post("stories/{storyId}/points", [LevelController::class, "pin"]);
    Route::put("stories/{storyId}/levels/{levelId}", [LevelController::class, "save"]);
    Route::delete("stories/{storyId}/chapters/{chapterId}/levels/{levelId}", [LevelController::class, "destroy"]);

    Route::get("content/levels/{hash}", [LevelController::class, "byHash"])
        ->where("hash", "[0-9a-f]{8}");

    // Publishing. The handler behind this existed for a long time with no
    // route to it, so an author had no way to release anything at all.
    Route::post("stories/{storyId}/publish", [ReleaseController::class, "store"]);
    Route::get("stories/{storyId}/releases", [ReleaseController::class, "index"]);

    // Leaderboards. Scoped to a release, because times are only comparable
    // within one frozen version of the content.
    Route::get("releases/{releaseId}/records", [RecordController::class, "index"]);
    Route::post("releases/{releaseId}/records", [RecordController::class, "store"])->middleware("throttle:run");

    // What people who have not signed in may play. The site's owner only.
    Route::put("catalog/{storyId}/guests", [CatalogController::class, "guests"]);

    // Rating a level, and how the release is doing against the canon bar.
    Route::post("releases/{releaseId}/levels/{levelId}/vote", [VoteController::class, "store"]);
    Route::get("releases/{releaseId}/standing", [VoteController::class, "standing"]);

    // The address to send a friend.
    Route::post("releases/{releaseId}/levels/{levelId}/link", [LinkController::class, "store"]);

    // Editing someone else's story, and offering the result back. The fork is
    // born on the first change, never on merely opening the editor.
    Route::post("releases/{releaseId}/edit", [ForkController::class, "edit"]);
    /*
     * Форк чужой истории.
     *
     * Маршрутов сюда не было вовсе, хотя контроллер и обработчики написаны:
     * форкнуть нельзя было ничего, включая канон. Тот же случай, что с
     * POST /points — готовое звено без двери наружу.
     */
    Route::post("releases/{releaseId}/fork", [ForkController::class, "fork"]);
    Route::put("releases/{releaseId}/edit", [ForkController::class, "edit"]);
    Route::post("forks/{forkStoryId}/propose", [ForkController::class, "propose"]);
    Route::get("stories/{storyId}/pulls", [ForkController::class, "index"]);
    Route::post("pulls/{pullRequestId}/decide", [ForkController::class, "decide"]);
    Route::get("stories/{storyId}/pull-requests", [ForkController::class, "index"]);
    Route::post("pull-requests/{pullRequestId}/decide", [ForkController::class, "decide"]);

    // Save slots: one story's worth of parallel runs.
    Route::get("stories/{storyId}/slots", [SlotController::class, "index"]);
    Route::post("stories/{storyId}/slots", [SlotController::class, "create"]);
    Route::patch("slots/{slotId}", [SlotController::class, "update"]);

    // Доиграть начатое на более свежей версии. GET спрашивает, можно ли;
    // POST переносит. Разделены потому, что предложение надо показать до того,
    // как игрок согласится, — иначе выбора у него нет.
    Route::get("slots/{slotId}/upgrade", [SlotController::class, "upgrade"]);
    Route::post("slots/{slotId}/upgrade", [SlotController::class, "upgrade"]);
    Route::post("slots/{slotId}/erase", [SlotController::class, "erase"]);
    Route::delete("slots/{slotId}", [SlotController::class, "destroy"]);

    // Achievements: what you have earned, and the standing across everyone.
    Route::get("me/awards", [AwardController::class, "mine"]);
    Route::get("ranking", [AwardController::class, "ranking"]);

    Route::get("progress", [ProgressController::class, "index"]);
    Route::post("progress/complete", [ProgressController::class, "complete"]);
});
