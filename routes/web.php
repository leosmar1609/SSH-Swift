<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\ExplorerController;
use App\Http\Controllers\TerminalController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ── Auth ────────────────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login',  [LoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.post');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ── Authenticated ────────────────────────────────────────────────────────────
// 'staff': conta de cliente só abre a Consulta de JSONs e os formatadores.
Route::middleware(['auth', 'staff'])->group(function () {

    Route::get('/', fn() => redirect()->route('connections.index'));

    // ── Consulta de JSONs (conta de cliente) ────────────────────────────────
    Route::prefix('consulta-json')->name('clientjson.')
        ->controller(\App\Http\Controllers\ClientJsonController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/chamada', 'call')->middleware('throttle:30,1')->name('call');
        });

    // Keep-alive ping — hit periodically from long-lived pages (editor, terminal)
    // so the session's last-activity keeps refreshing and CSRF tokens don't go stale.
    Route::get('/ping', fn() => response()->noContent())->name('ping');

    // ── Connections (CRUD) ───────────────────────────────────────────────────
    Route::resource('connections', ConnectionController::class);

    Route::post('connections/test-live', [ConnectionController::class, 'testLive'])
        ->name('connections.test.live');

    Route::post('connections/{connection}/test', [ConnectionController::class, 'test'])
        ->name('connections.test');

    Route::post('connections/{connection}/duplicate', [ConnectionController::class, 'duplicate'])
        ->name('connections.duplicate');

    // Terminal = full shell on the server, so admins only (a non-admin with a
    // shell could do everything the read-only Explorer blocks below).
    Route::get('connections/{connection}/terminal', [TerminalController::class, 'openTab'])
        ->middleware('admin')
        ->name('connections.terminal');

    // ── Quick connect (creates a Connection on the fly, then opens Explorer) ──
    Route::post('connections/quick-connect', [ConnectionController::class, 'quickConnect'])
        ->name('connections.quick-connect');

    // ── Explorer (File Manager IDE) ──────────────────────────────────────────
    Route::prefix('explorer/{connection}')->name('explorer.')->group(function () {

        Route::get('/',              [ExplorerController::class, 'show'])          ->name('show');
        Route::post('/connect',      [ExplorerController::class, 'connect'])       ->name('connect');
        Route::get('/directory',     [ExplorerController::class, 'directory'])     ->name('directory');
        Route::get('/file',          [ExplorerController::class, 'readFile'])      ->name('file.read');
        Route::get('/search',        [ExplorerController::class, 'search'])        ->name('search');
        Route::post('/favorites',    [ExplorerController::class, 'addFavorite'])   ->name('favorites.add');
        Route::delete('/favorites',  [ExplorerController::class, 'removeFavorite'])->name('favorites.remove');

        // Anything that changes files on the remote server: admins only.
        // Non-admins get the Explorer read-only (browse, open, copy).
        Route::middleware('admin')->group(function () {
            Route::post('/file/save',    [ExplorerController::class, 'saveFile'])      ->name('file.save');
            Route::post('/fs/file',      [ExplorerController::class, 'createFile'])   ->name('fs.file');
            Route::post('/fs/dir',       [ExplorerController::class, 'createDir'])    ->name('fs.dir');
            Route::post('/fs/rename',    [ExplorerController::class, 'rename'])        ->name('fs.rename');
            Route::delete('/fs/delete',  [ExplorerController::class, 'delete'])        ->name('fs.delete');
            Route::post('/fs/duplicate', [ExplorerController::class, 'duplicateFile'])->name('fs.duplicate');
        });

        Route::post('/shortcuts',              [ExplorerController::class, 'addShortcut'])    ->name('shortcuts.add');
        Route::post('/shortcuts/reorder',      [ExplorerController::class, 'reorderShortcuts'])->name('shortcuts.reorder');
        Route::delete('/shortcuts/{shortcut}', [ExplorerController::class, 'removeShortcut'])->name('shortcuts.remove');
        Route::patch('/shortcuts/{shortcut}',  [ExplorerController::class, 'updateShortcut'])->name('shortcuts.update');
    });

    // ── Docs generator ──────────────────────────────────────────────────────
    Route::get('/docs', fn() => view('docs.index'))->name('docs.index');

    // ── Guia do Log: como ler o log (todos os usuários) ─────────────────────
    Route::get('/guia-log', [\App\Http\Controllers\LogGuideController::class, 'index'])->name('logguide.index');

    // ── Análise de Log: buscar e analisar chamadas (todos os usuários) ──────
    // Só leitura; cada um só vê os próprios servidores e ambientes.
    Route::prefix('analise-log')->name('loganalysis.')
        ->controller(\App\Http\Controllers\LogAnalysisController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/chamada', 'call')->name('call');
            // Resumo do dia lê o log inteiro do dia: só administradores.
            Route::post('/dia', 'day')->middleware('admin')->name('day');
        });

    // Ambientes de log de cada servidor (ex.: Cognitivo, IA — cada um com seu caminho).
    // Só ADM configura; os usuários usam os ambientes que o ADM liberou.
    Route::middleware('admin')->prefix('connections/{connection}/ambientes')->name('logenv.')
        ->controller(\App\Http\Controllers\LogEnvironmentController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{environment}', 'update')->name('update');
            Route::delete('/{environment}', 'destroy')->name('destroy');
        });

    // ── HTTP Client ──────────────────────────────────────────────────────────
    Route::get('/httpclient', fn() => view('httpclient.index'))->name('httpclient.index');
    Route::post('/httpclient/proxy', [\App\Http\Controllers\HttpClientController::class, 'proxy'])->name('httpclient.proxy');

    // ── JSON Formatter ───────────────────────────────────────────────────────
    Route::get('/jsonformatter', fn() => view('jsonformatter.index'))->name('jsonformatter.index');

    // ── XML / HTML Formatter ─────────────────────────────────────────────────
    Route::get('/xmlformatter', fn() => view('xmlformatter.index'))->name('xmlformatter.index');

    // ── Users (admin only) ───────────────────────────────────────────────────
    Route::middleware('admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
    });

    // ── Monitor de Tabulações de cada servidor (admin only) ─────────────────
    // O banco é configurado uma vez por servidor (senha criptografada).
    Route::middleware('admin')->prefix('connections/{connection}/tabulacoes')->name('tabulacoes.')
        ->controller(\App\Http\Controllers\TabulacaoController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/configuracao', 'saveSettings')->name('settings.save');
            Route::delete('/configuracao', 'destroySettings')->name('settings.destroy');
            Route::post('/testar', 'test')->name('test');
            Route::post('/analisar', 'analyze')->name('analyze');
            Route::post('/registros', 'records')->name('records');
            Route::post('/exportar', 'export')->name('export');
        });
});
