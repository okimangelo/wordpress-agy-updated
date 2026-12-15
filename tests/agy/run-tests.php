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
use WordPress\Agy\Roots\BedrockConfig;
use WordPress\Agy\Roots\EnvLoader;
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

// --- Roots.io Integration: Bedrock, Sage & Trellis ---

test('Roots Bedrock: EnvLoader parses .env with coercion, interpolation, and precedence', static function (): void {
    $tmpDir = makeTempDir('agy_roots_env');
    try {
        file_put_contents(
            $tmpDir . DIRECTORY_SEPARATOR . '.env',
            implode("\n", [
                '# Comment line',
                'AGY_TEST_STR="hello world"',
                'AGY_TEST_BOOL_TRUE=true',
                'AGY_TEST_BOOL_FALSE=false',
                'AGY_TEST_NULL=null',
                'AGY_TEST_HOST=example.org',
                'AGY_TEST_URL="https://${AGY_TEST_HOST}/app"',
            ])
        );

        putenv('AGY_TEST_PRECEDENCE=from-os');
        $_ENV['AGY_TEST_PRECEDENCE'] = 'from-os';
        file_put_contents(
            $tmpDir . DIRECTORY_SEPARATOR . '.env.local',
            "AGY_TEST_PRECEDENCE=from-dotenv\nAGY_TEST_LOCAL=yes\n"
        );

        $loaded = EnvLoader::load($tmpDir, ['.env', '.env.local']);
        assertSame(2, count($loaded));
        assertSame('hello world', EnvLoader::get('AGY_TEST_STR'));
        assertSame(true, EnvLoader::get('AGY_TEST_BOOL_TRUE'));
        assertSame(false, EnvLoader::get('AGY_TEST_BOOL_FALSE'));
        assertSame(null, EnvLoader::get('AGY_TEST_NULL', 'fallback'));
        assertSame('https://example.org/app', EnvLoader::get('AGY_TEST_URL'));
        assertSame('from-os', EnvLoader::get('AGY_TEST_PRECEDENCE'), 'OS env must win over .env');
        assertSame('yes', EnvLoader::get('AGY_TEST_LOCAL'));
    } finally {
        removeDirRecursive($tmpDir);
    }
});

test('Roots Bedrock: BedrockConfig registry & RestApi health roots telemetry', static function (): void {
    BedrockConfig::reset();
    BedrockConfig::define('AGY_BEDROCK_SAMPLE', 'enabled');
    assertSame('enabled', BedrockConfig::get('AGY_BEDROCK_SAMPLE'));
    BedrockConfig::remove('AGY_BEDROCK_SAMPLE');
    assertSame('default', BedrockConfig::get('AGY_BEDROCK_SAMPLE', 'default'));

    /** @var RestApi $rest */
    $rest   = wp_agy()->get(RestApi::class);
    $health = $rest->healthPayload();
    assertTrue(isset($health['roots']) && is_array($health['roots']), 'healthPayload must include roots telemetry');
    assertSame(true, $health['roots']['enabled']);
    assertSame(true, $health['roots']['bedrock_config_active']);
    assertSame(true, $health['roots']['composer_manifest']);
    assertSame(true, $health['roots']['sage_theme_workflow']);
    assertSame(true, $health['roots']['trellis_ops_present']);

    // Verify Composer manifests expose wordpress-core and pull WP AGY from GitHub VCS
    $rootComposer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);
    assertSame('wordpress-core', $rootComposer['type']);
    assertSame('7.1.5', $rootComposer['provide']['roots/wordpress-core-implementation'] ?? null);

    $bedrockComposer = json_decode((string) file_get_contents(__DIR__ . '/../../ops/bedrock/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    assertSame('https://github.com/okimangelo/wordpress-agy-updated', $bedrockComposer['repositories'][0]['url'] ?? null);
    assertSame('dev-main', $bedrockComposer['require']['okimangelo/wordpress-agy-updated'] ?? null);
    assertSame('web/wp', $bedrockComposer['extra']['wordpress-install-dir'] ?? null);
});

test('Roots Sage: SageBridge resolves Vite fallback/manifest/hot assets and renders Blade views', static function (): void {
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/app/View/Composers/AppComposer.php';
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/SageBridge.php';

    $tmpTheme = makeTempDir('agy_sage_theme');
    try {
        // 1. Fallback mode (no hot file, no manifest)
        $bridge = new \AgyBuilder\SageBridge($tmpTheme, 'https://example.org/wp-content/themes/agy-builder');
        $fallback = $bridge->resolveAssets();
        assertSame('fallback', $fallback['mode']);

        // 2. Manifest mode (npm run build)
        mkdir($tmpTheme . '/public/build', 0755, true);
        file_put_contents(
            $tmpTheme . '/public/build/manifest.json',
            json_encode([
                'resources/js/app.js'   => ['file' => 'assets/app-abc123.js', 'css' => ['assets/app-abc123.css']],
                'resources/css/app.css' => ['file' => 'assets/styles-def456.css'],
            ], JSON_THROW_ON_ERROR)
        );
        $manifest = $bridge->resolveAssets();
        assertSame('manifest', $manifest['mode']);
        assertSame(['https://example.org/wp-content/themes/agy-builder/public/build/assets/app-abc123.js'], $manifest['scripts']);
        assertSame(2, count($manifest['styles']));

        // 3. Hot HMR mode (npm run dev)
        file_put_contents($tmpTheme . '/public/hot', 'http://localhost:5173');
        $hot = $bridge->resolveAssets();
        assertSame('hot', $hot['mode']);
        assertSame('http://localhost:5173/@vite/client', $hot['scripts'][0]);

        // 4. Blade template compilation & view rendering with escaping + @include
        $realBridge = new \AgyBuilder\SageBridge(
            __DIR__ . '/../../wp-content/themes/agy-builder',
            'https://example.org/wp-content/themes/agy-builder'
        );
        $html = $realBridge->renderView('layouts.app', [
            'title'    => 'Hello <Sage>',
            'subtitle' => 'Vite + Tailwind',
            'content'  => '<p>Trusted HTML</p>',
        ]);
        assertTrue(str_contains($html, 'Hello &lt;Sage&gt;'), 'Blade {{ }} must auto-escape HTML');
        assertTrue(str_contains($html, 'Vite + Tailwind'), 'Blade @include must render partial');
        assertTrue(str_contains($html, '<p>Trusted HTML</p>'), 'Blade {!! !!} must emit raw HTML');
    } finally {
        removeDirRecursive($tmpTheme);
    }
});

test('AGY Builder Customizer: Google Fonts URL builder and H1-H6 / Body typography CSS', static function (): void {
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/RestController.php';
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/Customizer.php';

    $fonts = \AgyBuilder\Customizer::googleFonts();
    assertTrue(count($fonts) >= 30, 'Should provide 30+ Google Fonts + System UI');
    assertTrue(isset($fonts['Plus Jakarta Sans'], $fonts['Inter'], $fonts['Playfair Display']));

    // System UI only -> no external Google Fonts request
    assertSame(null, \AgyBuilder\Customizer::buildGoogleFontsUrl([
        'bodyFont'    => 'System UI',
        'headingFont' => 'System UI',
    ]));

    // Distinct Heading + Body Google Fonts -> single combined CSS2 URL
    $url = \AgyBuilder\Customizer::buildGoogleFontsUrl([
        'headingFont'   => 'Playfair Display',
        'headingWeight' => '800',
        'bodyFont'      => 'Plus Jakarta Sans',
        'bodyWeight'    => '400',
    ]);
    assertTrue(is_string($url) && str_starts_with($url, 'https://fonts.googleapis.com/css2?'));
    assertTrue(str_contains((string) $url, 'family=Plus+Jakarta+Sans:wght@'));
    assertTrue(str_contains((string) $url, 'family=Playfair+Display:wght@'));
    assertTrue(str_contains((string) $url, '&display=swap'));

    // Compiled typography CSS for H1-H6, Body, Buttons, Header/Footer & Boxed Layout
    $css = \AgyBuilder\Customizer::buildCss(array_merge(\AgyBuilder\RestController::defaultGlobals(), [
        'headingFont'      => 'Playfair Display',
        'bodyFont'         => 'Inter',
        'bodySize'         => 17,
        'h1Size'           => 54,
        'h2Size'           => 40,
        'h3Size'           => 30,
        'h4Size'           => 24,
        'h5Size'           => 19,
        'h6Size'           => 16,
        'headingTransform' => 'uppercase',
        'layoutWidth'      => 'boxed',
        'headerBgColor'    => '#111c2d',
        'footerBgColor'    => '#0b1120',
    ]));
    assertTrue(str_contains($css, '--agy-font-heading:"Playfair Display", Georgia, serif'));
    assertTrue(str_contains($css, '--agy-font-body:"Inter", system-ui, sans-serif'));
    assertTrue(str_contains($css, '--agy-body-size:17px'));
    assertTrue(str_contains($css, '--agy-h1-size:54px'));
    assertTrue(str_contains($css, '--agy-h6-size:16px'));
    assertTrue(str_contains($css, '--agy-heading-transform:uppercase'));
    assertTrue(str_contains($css, 'h1,.agy-hero-title{font-size:clamp('));
    assertTrue(str_contains($css, '.agy-site-header{background:var(--agy-header-bg);}'));
    assertTrue(str_contains($css, '.agy-site-main{max-width:var(--agy-container)'));
});

test('AGY Builder Page Templates: 5 WP PHP page templates + 8 starter builder templates', static function (): void {
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/Templates.php';

    $phpTemplates = [
        'template-full-width.php',
        'template-blank.php',
        'template-sidebar-right.php',
        'template-sidebar-left.php',
        'template-boxed.php',
    ];
    foreach ($phpTemplates as $file) {
        $full = __DIR__ . '/../../wp-content/themes/agy-builder/page-templates/' . $file;
        assertTrue(is_file($full), "Missing WP page template: {$file}");
        $src = (string) file_get_contents($full);
        assertTrue(str_contains($src, 'Template Name:'), "Missing Template Name header in {$file}");
    }

    $all = \AgyBuilder\Templates::all();
    assertTrue(count($all) >= 8, 'Expected at least 8 starter builder templates');
    $ids = [];
    foreach ($all as $tpl) {
        assertTrue(!empty($tpl['id']) && !in_array($tpl['id'], $ids, true), 'Duplicate or empty template ID');
        $ids[] = $tpl['id'];
        assertTrue(!empty($tpl['name']) && !empty($tpl['category']));
        assertTrue(is_array($tpl['layout']['sections'] ?? null) && count($tpl['layout']['sections']) >= 2);
    }
});

test('AGY Theme Builder: display rules, priority resolution, global section sync & header/footer widgets', static function (): void {
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/ThemeBuilder.php';
    require_once __DIR__ . '/../../wp-content/themes/agy-builder/inc/Renderer.php';

    // 1. Display rules + exclude_ids
    assertTrue(\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'entire_site'], ['post_id' => 5, 'post_type' => 'page']));
    assertTrue(!\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'entire_site', 'exclude_ids' => [5]], ['post_id' => 5, 'post_type' => 'page']));
    assertTrue(\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'front_page'], ['post_id' => 2, 'is_front_page' => true]));
    assertTrue(!\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'front_page'], ['post_id' => 9, 'is_front_page' => false]));
    assertTrue(\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'all_posts'], ['post_id' => 11, 'post_type' => 'post']));
    assertTrue(\AgyBuilder\ThemeBuilder::matchesDisplayRules(['location' => 'specific_ids', 'include_ids' => '14, 27'], ['post_id' => 27, 'post_type' => 'page']));

    // 2. Priority resolution: specific_ids > front_page > entire_site
    $candidates = [
        ['id' => 101, 'part_type' => 'header', 'display_rules' => ['location' => 'entire_site'], 'layout' => []],
        ['id' => 102, 'part_type' => 'header', 'display_rules' => ['location' => 'front_page'], 'layout' => []],
        ['id' => 103, 'part_type' => 'header', 'display_rules' => ['location' => 'specific_ids', 'include_ids' => [42]], 'layout' => []],
    ];
    $forHome = \AgyBuilder\ThemeBuilder::resolveActivePart('header', $candidates, ['post_id' => 2, 'is_front_page' => true]);
    assertSame(102, $forHome['id'] ?? null, 'Front page header should beat entire_site');

    $forLanding = \AgyBuilder\ThemeBuilder::resolveActivePart('header', $candidates, ['post_id' => 42, 'is_front_page' => true]);
    assertSame(103, $forLanding['id'] ?? null, 'Specific ID header should beat front_page');

    // 3. Global Section expansion
    $pageLayout = [
        'version'  => 1,
        'sections' => [
            ['id' => 'local_1', 'globalId' => 77, 'globalTitle' => 'Global CTA', 'columns' => []],
        ],
    ];
    $expanded = \AgyBuilder\ThemeBuilder::expandGlobalSections($pageLayout, static function (int $id): ?array {
        if ($id !== 77) {
            return null;
        }
        return \AgyBuilder\ThemeBuilder::defaultPresetLayout('section')['sections'][0];
    });
    assertSame(77, $expanded['sections'][0]['globalId'] ?? null);
    assertSame('cta-banner', $expanded['sections'][0]['columns'][0]['widgets'][0]['type'] ?? null);

    // 4. Header & Footer preset layouts + site-logo / nav-menu rendering
    $hdrPreset = \AgyBuilder\ThemeBuilder::defaultPresetLayout('header');
    $ftrPreset = \AgyBuilder\ThemeBuilder::defaultPresetLayout('footer');
    assertSame(3, count($hdrPreset['sections'][0]['columns']));
    assertSame(4, count($ftrPreset['sections'][0]['columns']));

    // Standalone escape shims for unit-test rendering outside WordPress
    if (!function_exists('esc_attr')) {
        function esc_attr(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
    }
    if (!function_exists('esc_html')) {
        function esc_html(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
    }
    if (!function_exists('esc_url')) {
        function esc_url(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
    }
    $hdrHtml = \AgyBuilder\Renderer::renderLayout($hdrPreset);
    assertTrue(str_contains($hdrHtml, 'agy-site-logo'), 'Header preset must render site-logo widget');
    assertTrue(str_contains($hdrHtml, 'agy-tb-nav'), 'Header preset must render nav-menu widget');
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
