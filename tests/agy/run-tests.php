<?php

declare(strict_types=1);

/**
 * Automated Test Suite for WordPress AGY Core Upgrades (Upgrades 1-8).
 *
 * Run: php tests/agy/run-tests.php
 */

require_once __DIR__ . '/../../wp-includes/agy/bootstrap.php';

use WordPress\Agy\AgentWeb\GeoContentNegotiator;
use WordPress\Agy\AgentWeb\McpAbilitiesBridge;
use WordPress\Agy\AgentWeb\ModernAuthManager;
use WordPress\Agy\AgentWeb\OpenApiGenerator;
use WordPress\Agy\Cache\AssetOrchestrator;
use WordPress\Agy\Cache\SurrogateCacheEngine;
use WordPress\Agy\Collaboration\EditorialStateMachine;
use WordPress\Agy\Collaboration\SyncDocumentBroker;
use WordPress\Agy\Container\ServiceContainer;
use WordPress\Agy\Data\ContentSchema;
use WordPress\Agy\Data\MigrationRunner;
use WordPress\Agy\Data\OptionsBudgetMonitor;
use WordPress\Agy\Data\QueryBuilder;
use WordPress\Agy\Data\SqlSchemaCompiler;
use WordPress\Agy\Hooks\TypedHookRegistry;
use WordPress\Agy\Multilingual\LocaleRouter;
use WordPress\Agy\Multilingual\TranslationGraph;
use WordPress\Agy\RestApi;
use WordPress\Agy\Runtime\RuntimeRequirements;
use WordPress\Agy\Security\PackageSigner;
use WordPress\Agy\Security\PermissionManifest;
use WordPress\Agy\Security\SandboxGuard;
use WordPress\Agy\Updates\AtomicUpdater;
use WordPress\Agy\Updates\DependencyResolver;

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
}

function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($msg !== '' ? $msg . ': ' : '') .
            'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function makeTempDir(string $prefix): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . '_' . bin2hex(random_bytes(5));
    mkdir($dir, 0755, true);
    return $dir;
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

// --- Upgrade 3: Core Runtime, DI Container & Typed Hooks ---

test('Upgrade 3: RuntimeRequirements enforces PHP 8.3+ floor', static function (): void {
    assertTrue(RuntimeRequirements::meetsMinimumPhp('8.3.0'));
    assertTrue(RuntimeRequirements::meetsMinimumPhp('8.4.22'));
    assertTrue(!RuntimeRequirements::meetsMinimumPhp('7.4.33'));
    $telemetry = RuntimeRequirements::telemetry();
    assertTrue($telemetry['php_ok']);
});

test('Upgrade 3: ServiceContainer singleton, auto-wiring, and tags', static function (): void {
    $c = wp_agy();
    $a = $c->get(TypedHookRegistry::class);
    $b = $c->get(TypedHookRegistry::class);
    assertSame($a, $b, 'Singleton must return identical instance');

    $local = new ServiceContainer();
    $local->singleton(SqlSchemaCompiler::class, SqlSchemaCompiler::class);
    $local->tag('data', [SqlSchemaCompiler::class]);
    assertSame(1, count($local->tagged('data')));
});

test('Upgrade 3: TypedHookRegistry enforces payload types', static function (): void {
    $hooks = new TypedHookRegistry();
    $hooks->defineContract('agy.price.format', 'float');
    $hooks->listen('agy.price.format', static fn (float $v): float => round($v * 1.12, 2));
    assertSame(112.0, $hooks->filter('agy.price.format', 100.0));

    $threw = false;
    try {
        $hooks->filter('agy.price.format', 'not-a-float');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    assertTrue($threw, 'Expected InvalidArgumentException for mismatched hook payload type');
});

// --- Upgrade 1: Security Signing, Manifests & Sandboxing ---

test('Upgrade 1: PackageSigner signs, verifies, and catches file tampering', static function (): void {
    $dir = makeTempDir('wp_agy_pkg');
    try {
        file_put_contents($dir . '/plugin.php', "<?php echo 'hello';\n");
        $signer = new PackageSigner();
        $keys   = $signer->generateKeyPair();
        $signer->trustKey('wp-org-2026', $keys['public_key'], $keys['algorithm']);

        $sig = $signer->signDirectory($dir, 'wp-org-2026', $keys['secret_key'], $keys['algorithm']);
        assertTrue($signer->verifyDirectory($dir, $sig), 'Valid package should verify');

        // Tamper with file
        file_put_contents($dir . '/plugin.php', "<?php echo 'pwned';\n");
        assertTrue(!$signer->verifyDirectory($dir, $sig), 'Tampered package must fail verification');
    } finally {
        removeDirRecursive($dir);
    }
});

test('Upgrade 1: PermissionManifest parsing, wildcard host matching, and diffs', static function (): void {
    $v1 = PermissionManifest::fromJson(json_encode([
        'slug'        => 'acme-pay',
        'version'     => '1.0.0',
        'permissions' => ['db:custom_table', 'network:outbound[*.stripe.com]'],
    ], JSON_THROW_ON_ERROR));

    $v2 = PermissionManifest::fromJson(json_encode([
        'slug'        => 'acme-pay',
        'version'     => '2.0.0',
        'permissions' => ['db:custom_table', 'network:outbound[*.stripe.com]', 'users:read'],
    ], JSON_THROW_ON_ERROR));

    assertTrue($v1->grants('network:outbound[api.stripe.com]'));
    assertTrue(!$v1->grants('network:outbound[evil.example]'));
    assertSame(['users:read'], $v1->diff($v2)['added']);

    $guard = new SandboxGuard(SandboxGuard::MODE_ENFORCE);
    $guard->registerManifest($v1);
    assertTrue($guard->checkOutboundUrl('acme-pay', 'https://api.stripe.com/v1/charges'));

    $blocked = false;
    try {
        $guard->checkOutboundUrl('acme-pay', 'https://exfil.bad.tld/steal');
    } catch (RuntimeException) {
        $blocked = true;
    }
    assertTrue($blocked, 'SandboxGuard must block undeclared outbound host in enforce mode');
});

// --- Upgrade 2: Structured Content, SQL Compilation, Migrations & Options Budget ---

test('Upgrade 2: ContentSchema validates payloads and compiles MySQL & SQLite DDL', static function (): void {
    $schema = (new ContentSchema('products', 'wp_agy_products', 1))
        ->field('sku', 'string', ['length' => 64, 'unique' => true])
        ->field('price', 'float', ['index' => true])
        ->field('status', 'enum', ['values' => ['draft', 'active', 'archived'], 'default' => 'draft'])
        ->compositeIndex(['status', 'price']);

    assertSame([], $schema->validate(['sku' => 'SKU-100', 'price' => 49.99, 'status' => 'active']));
    assertTrue(count($schema->validate(['sku' => 'SKU-100', 'price' => 'bad', 'status' => 'invalid'])) === 2);

    $compiler  = new SqlSchemaCompiler();
    $mysqlDdl  = $compiler->compile($schema, SqlSchemaCompiler::DIALECT_MYSQL);
    $sqliteDdl = $compiler->compile($schema, SqlSchemaCompiler::DIALECT_SQLITE);

    assertTrue(str_contains($mysqlDdl[0], 'AUTO_INCREMENT PRIMARY KEY'));
    assertTrue(str_contains($mysqlDdl[0], "ENUM('draft', 'active', 'archived')"));
    assertTrue(str_contains($sqliteDdl[0], 'INTEGER PRIMARY KEY AUTOINCREMENT'));
});

test('Upgrade 2: QueryBuilder parameterized SQL & MigrationRunner up/down', static function (): void {
    $qb = (new QueryBuilder('wp_agy_products', SqlSchemaCompiler::DIALECT_MYSQL))
        ->select(['id', 'sku', 'price'])
        ->where('status', '=', 'active')
        ->where('price', '<=', 100.0)
        ->orderBy('price', 'DESC')
        ->limit(10, 0);

    $compiled = $qb->toSelectSql();
    assertSame(
        'SELECT `id`, `sku`, `price` FROM `wp_agy_products` WHERE `status` = ? AND `price` <= ? ORDER BY `price` DESC LIMIT 10 OFFSET 0',
        $compiled['sql']
    );
    assertSame(['active', 100.0], $compiled['bindings']);

    $state  = [];
    $runner = new MigrationRunner();
    $runner->register('2026_01_create_products', static function () use (&$state): void {
        $state[] = 'up:products';
    }, static function () use (&$state): void {
        $state[] = 'down:products';
    }, 'v1');

    assertSame(['2026_01_create_products'], $runner->migrate());
    assertSame([], $runner->migrate(), 'Second migrate should be idempotent');
    assertSame(['2026_01_create_products'], $runner->rollback(1));
    assertSame(['up:products', 'down:products'], $state);
});

test('Upgrade 2: OptionsBudgetMonitor flags autoload bloat', static function (): void {
    $monitor = new OptionsBudgetMonitor(maxAutoloadBytes: 1000, keyWarnBytes: 300);
    $report  = $monitor->audit([
        'siteurl'    => 'https://example.org',
        'heavy_blob' => str_repeat('x', 1200),
    ]);
    assertTrue(!$report['within_budget']);
    assertSame('heavy_blob', $report['oversized_keys'][0]['name']);
});

// --- Upgrade 4: Atomic Updates & SemVer Dependency Resolution ---

test('Upgrade 4: AtomicUpdater updates cleanly and auto-rolls back on broken code', static function (): void {
    $root   = makeTempDir('wp_agy_upd');
    $target = $root . '/plugin-live';
    $good   = $root . '/plugin-v2';
    $bad    = $root . '/plugin-v3-broken';
    mkdir($target, 0755, true);
    mkdir($good, 0755, true);
    mkdir($bad, 0755, true);

    try {
        file_put_contents($target . '/index.php', "<?php return 'v1';\n");
        file_put_contents($good . '/index.php', "<?php return 'v2';\n");
        file_put_contents($bad . '/index.php', "<?php function broken( {\n");

        $updater = new AtomicUpdater();
        $resGood = $updater->apply($target, $good, $updater->verifyPhpSyntax(...));
        assertSame('updated', $resGood['status']);
        assertTrue(str_contains((string) file_get_contents($target . '/index.php'), 'v2'));

        // Pre-check catches broken syntax before swap
        $resBad = $updater->apply($target, $bad, $updater->verifyPhpSyntax(...));
        assertSame('aborted_precheck', $resBad['status']);
        assertTrue(str_contains((string) file_get_contents($target . '/index.php'), 'v2'));

        // Simulate post-swap failure to test automatic rollback
        $stagedRoll = $root . '/plugin-v4';
        mkdir($stagedRoll, 0755, true);
        file_put_contents($stagedRoll . '/index.php', "<?php return 'v4';\n");
        $calls = 0;
        $resRb = $updater->apply($target, $stagedRoll, static function () use (&$calls): bool {
            $calls++;
            return $calls === 1; // pass pre-check, fail post-check
        });
        assertSame('rolled_back', $resRb['status']);
        assertTrue($resRb['rolled_back']);
        assertTrue(str_contains((string) file_get_contents($target . '/index.php'), 'v2'), 'Target must be restored to v2');
    } finally {
        removeDirRecursive($root);
    }
});

test('Upgrade 4: DependencyResolver deduplicates compatible versions & flags conflicts', static function (): void {
    $resolver = new DependencyResolver();
    $result   = $resolver->resolve(
        [
            'plugin-a' => ['psr/log' => '^3.0', 'guzzle/http' => '^7.5'],
            'plugin-b' => ['psr/log' => '^3.1', 'guzzle/http' => '^6.0'],
        ],
        [
            'psr/log'     => ['3.0.0', '3.1.2', '3.2.0'],
            'guzzle/http' => ['6.5.8', '7.8.1'],
        ]
    );

    assertSame('3.2.0', $result['resolved']['psr/log']);
    assertTrue(isset($result['conflicts']['guzzle/http']));
});

// --- Upgrade 5: Edge-Aware Surrogate Cache & Asset Pipeline ---

test('Upgrade 5: SurrogateCacheEngine emits CDN headers and purges by tag', static function (): void {
    $cache = new SurrogateCacheEngine();
    $cache->put('/hello-world', '<h1>Hello</h1>', ['post:42', 'archive:posts'], 600);
    $cache->put('/about', '<h1>About</h1>', ['post:99'], 600);

    $hit = $cache->get('/hello-world');
    assertTrue($hit !== null);
    assertSame('post:42,archive:posts', $hit['headers']['Cache-Tag']);
    assertSame('post:42 archive:posts', $hit['headers']['Surrogate-Key']);

    assertSame(1, $cache->purgeByTags(['post:42']));
    assertSame(null, $cache->get('/hello-world'));
    assertTrue($cache->get('/about') !== null, 'Unrelated page should remain cached');
});

test('Upgrade 5: AssetOrchestrator generates importmap and checks Critical CSS budget', static function (): void {
    $assets = new AssetOrchestrator();
    $assets->registerModule('@wordpress/interactivity', '/wp-includes/js/dist/interactivity.min.js');
    $assets->trackAsset('legacy-slider', '/slider.js', true, 48000);
    $assets->trackAsset('modern-mod', '/mod.js', false, 4000);

    assertTrue(str_contains($assets->renderImportMapTag(), '"@wordpress/interactivity"'));
    assertSame(1, count($assets->getRenderBlockingAssets()));

    $css = $assets->inlineCriticalCss("/* hero */ body { margin: 0; color: #111; }");
    assertTrue($css['within_budget']);
    assertTrue(str_contains($css['html'], 'body{margin:0;color:#111;}'));
});

// --- Upgrade 6: Native Phase 4 Multilingual ---

test('Upgrade 6: TranslationGraph stale detection & LocaleRouter hreflang', static function (): void {
    $graph = new TranslationGraph();
    $graph->link('grp-home', 'en', 10, 'Welcome v1', true);
    $graph->link('grp-home', 'es', 11, 'Welcome v1', false);
    assertSame([], $graph->getStaleLocales('grp-home'));

    $graph->updateCanonicalContent('grp-home', 'en', 'Welcome v2 (updated)');
    assertSame(['es'], $graph->getStaleLocales('grp-home'));

    $router = new LocaleRouter('en', ['en', 'es', 'fr']);
    assertSame(['locale' => 'es', 'path' => '/pricing', 'prefixed' => true], $router->parsePath('/es/pricing'));
    assertSame('es', $router->resolveFallback('es-MX'));
    assertSame('en', $router->resolveFallback('ja-JP'));

    $tags = $router->buildHreflangTags('https://example.org', ['en' => '/pricing', 'es' => '/precios']);
    assertSame(3, count($tags)); // en, es, x-default
    assertTrue(str_contains($tags[2], 'hreflang="x-default"'));
});

// --- Upgrade 7: Collaboration & Editorial State Machine ---

test('Upgrade 7: EditorialStateMachine role guards & atomic Scheduled Bundles', static function (): void {
    $wf = new EditorialStateMachine();
    $wf->setInitialState(101, 'draft');
    $wf->setInitialState(102, 'draft');

    $wf->transition(101, 'in_review', 'alice', ['edit_posts']);
    $wf->transition(101, 'legal_review', 'bob', ['edit_others_posts']);

    $denied = false;
    try {
        $wf->transition(101, 'approved', 'bob', ['edit_others_posts']);
    } catch (RuntimeException) {
        $denied = true;
    }
    assertTrue($denied, 'Legal review approval requires approve_legal capability');

    $wf->transition(101, 'approved', 'counsel', ['approve_legal']);
    $wf->scheduleBundle('launch-q4', [101, 102], 1800000000, 'editor', ['publish_posts']);

    assertSame([], $wf->publishDueBundles(1799999999));
    assertSame(['launch-q4'], $wf->publishDueBundles(1800000000));
    assertSame('published', $wf->getState(101));
    assertSame('published', $wf->getState(102));
});

test('Upgrade 7: SyncDocumentBroker presence, revisions & block suggestions', static function (): void {
    $broker = new SyncDocumentBroker();
    $broker->initDocument(55, ['b1' => '<p>Intro</p>']);
    $broker->heartbeat(55, 'user:alice', 60);
    assertSame(['user:alice'], $broker->getActiveUsers(55));

    $patch = $broker->applyBlockPatch(55, 1, 'b1', '<p>Intro updated</p>');
    assertSame(2, $patch['revision']);

    $sugId = $broker->proposeSuggestion(55, 'b1', 'user:bob', '<p>Intro polished</p>');
    $rev   = $broker->resolveSuggestion(55, $sugId, true);
    assertSame(3, $rev);
    assertSame('<p>Intro polished</p>', $broker->getSnapshot(55)['blocks']['b1']);
});

// --- Upgrade 8: Modern Auth, OpenAPI 3.1, MCP Bridge & GEO ---

test('Upgrade 8: ModernAuthManager Passkey challenge, TOTP 2FA & OAuth 2.1 PKCE', static function (): void {
    $auth = new ModernAuthManager();

    // Passkey challenge lifecycle
    $challenge  = $auth->issueWebAuthnChallenge(7, 'example.org', 'https://example.org');
    $clientData = json_encode([
        'type'      => 'webauthn.create',
        'challenge' => $challenge['challenge'],
        'origin'    => 'https://example.org',
    ], JSON_THROW_ON_ERROR);
    assertTrue($auth->completePasskeyRegistration($challenge['challenge'], $clientData, 'cred-abc', 'PUBKEY'));
    assertTrue(!$auth->completePasskeyRegistration($challenge['challenge'], $clientData, 'cred-abc', 'PUBKEY'), 'Replay must fail');
    assertSame(1, count($auth->getUserPasskeys(7)));

    // RFC 6238 TOTP
    $secret = $auth->generateTotpSecret();
    $now    = 1764672000;
    $code   = $auth->computeTotpCode($secret, $now);
    assertTrue($auth->verifyTotpCode($secret, $code, $now + 25));
    assertTrue(!$auth->verifyTotpCode($secret, '000000', $now) || $code === '000000');

    // OAuth 2.1 PKCE S256
    $verifier  = str_repeat('a', 64);
    $pkceChall = ModernAuthManager::base64UrlEncode(hash('sha256', $verifier, true));
    assertTrue($auth->verifyPkceS256($verifier, $pkceChall));
    assertTrue(!$auth->verifyPkceS256(str_repeat('b', 64), $pkceChall));
});

test('Upgrade 8: OpenAPI 3.1, MCP JSON-RPC Bridge & GEO Markdown/llms.txt', static function (): void {
    /** @var RestApi $rest */
    $rest    = wp_agy()->get(RestApi::class);
    $openApi = $rest->openApiPayload();
    assertSame('3.1.0', $openApi['openapi']);
    assertTrue(isset($openApi['paths']['/wp-json/agy/v1/content/translations']));

    /** @var McpAbilitiesBridge $mcp */
    $mcp  = wp_agy()->get(McpAbilitiesBridge::class);
    $list = $mcp->handleJsonRpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
    assertTrue(count($list['result']['tools']) >= 2);

    $callForbidden = $mcp->handleJsonRpc(
        ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'agy.cache.purge', 'arguments' => ['tags' => ['post:1']]]],
        ['read']
    );
    assertSame(-32003, $callForbidden['error']['code']);

    $callOk = $mcp->handleJsonRpc(
        ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'agy.site.health', 'arguments' => []]],
        ['read']
    );
    assertSame(false, $callOk['result']['isError']);

    $geo = new GeoContentNegotiator();
    assertTrue($geo->wantsMarkdown('text/markdown, text/html;q=0.8'));
    $md = $geo->renderPostAsMarkdown([
        'title'        => 'WordPress 8 Vision',
        'url'          => 'https://example.org/wp8',
        'published_at' => '2026-12-02',
        'html'         => '<!-- wp:paragraph --><p>Hello <strong>World</strong></p><!-- /wp:paragraph -->',
    ]);
    assertTrue(str_contains($md, '# WordPress 8 Vision'));
    assertTrue(str_contains($md, 'Hello **World**'));

    $llms = $geo->renderLlmsTxt('Acme Press', 'Modern publishing site.', [
        ['title' => 'Docs', 'url' => 'https://example.org/docs', 'summary' => 'API docs'],
    ]);
    assertTrue(str_contains($llms, '- [Docs](https://example.org/docs): API docs'));
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
