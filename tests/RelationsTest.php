<?php

declare(strict_types=1);

namespace Astral\DbFake\Tests;

use Astral\DbFake\Console\AbstractCommand;
use Core\Console\Console;
use PDO;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[BackupGlobals(true)]
final class RelationsTest extends TestCase
{
    private string $app;

    protected function setUp(): void
    {
        $_ENV['APP_ENV'] = 'testing';
        $this->app = sys_get_temp_dir() . '/dbfake-' . bin2hex(random_bytes(4));
        mkdir($this->app . '/config', 0700, true);
    }

    protected function tearDown(): void
    {
        gc_collect_cycles();
        array_map(unlink(...), [...glob($this->app . '/config/*'), ...glob($this->app . '/*.sqlite')]);
        rmdir($this->app . '/config');
        rmdir($this->app);
    }

    /** @return iterable<string, array{string}> */
    public static function schemas(): iterable
    {
        foreach (['starter', 'forum', 'blog', 'shop'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('schemas')]
    public function testRemplitLesSchemasDesApplications(string $name): void
    {
        $sql = (string) file_get_contents(__DIR__ . "/Fixtures/{$name}-schema.sql");
        // Les fixtures de Mask contiennent quelques lignes témoins.
        $pdo = $this->database((string) preg_replace('/^INSERT .*$/m', '', $sql));

        [$code, $output] = $this->console(['db:fake', '--count=30', '--seed=7']);

        $this->assertSame(0, $code, $output);
        $pdo = $this->pdo();
        $this->assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll());
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $rows = (int) $pdo->query("SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn();
            if (in_array($table, ['migrations', 'jobs', 'failed_jobs', 'remember_tokens'], true)) {
                $this->assertSame(0, $rows, $table);
            } else {
                $this->assertSame(30, $rows, $table);
            }
        }
    }

    public function testRelationsNonDeclareesEtCycle(): void
    {
        $this->database((string) preg_replace('/^INSERT .*$/m', '', (string) file_get_contents(__DIR__ . '/Fixtures/forum-schema.sql')));

        $this->assertSame(0, $this->console(['db:fake', '--count=15'])[0]);
        $pdo = $this->pdo();
        foreach (['topics.forum_id:forums', 'posts.topic_id:topics', 'posts.user_id:users', 'forums.created_by:users', 'topics.first_post_id:posts'] as $relation) {
            [$source, $target] = explode(':', $relation);
            [$table, $column] = explode('.', $source);
            $orphans = "SELECT COUNT(*) FROM {$table} WHERE {$column} IS NOT NULL AND {$column} NOT IN (SELECT id FROM {$target})";
            $this->assertSame(0, (int) $pdo->query($orphans)->fetchColumn(), $relation);
        }
        // Le premier message d'un sujet appartient à ce sujet.
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM topics t JOIN posts p ON p.id = t.first_post_id WHERE p.topic_id <> t.id')->fetchColumn());
    }

    public function testMemeGraineMemesValeurs(): void
    {
        $dumps = [];
        foreach ([1, 2] as $run) {
            $this->database((string) file_get_contents(__DIR__ . '/Fixtures/blog-schema.sql'), "base{$run}");
            $this->assertSame(0, $this->console(['db:fake', '--count=10', '--seed=42'])[0]);
            $pdo = $this->pdo("base{$run}");
            $dumps[] = [
                $pdo->query('SELECT title, slug, body, category_id FROM blog_posts ORDER BY id')->fetchAll(PDO::FETCH_NUM),
                $pdo->query('SELECT name, email, created_at FROM users ORDER BY id')->fetchAll(PDO::FETCH_NUM),
            ];
        }

        $this->assertSame($dumps[0], $dumps[1]);
    }

    public function testCasLimitesPresentsSeulementSurDemande(): void
    {
        $this->database('CREATE TABLE t (id INTEGER PRIMARY KEY, name VARCHAR(30) NOT NULL, title VARCHAR(60) NOT NULL, body TEXT, born_on DATE NOT NULL)');

        $this->assertSame(0, $this->console(['db:fake', '--count=8', '--edge-cases'])[0]);

        $rows = $this->pdo()->query('SELECT name, title, body, born_on FROM t ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        $this->assertSame(30, mb_strlen($rows[1][0]));
        $this->assertSame(60, mb_strlen($rows[1][1]));
        $this->assertStringContainsString("d'Œuvre", $rows[2][0]);
        $this->assertStringContainsString('🎉', $rows[3][1]);
        $this->assertNull($rows[4][2]);
        $this->assertSame(10, strlen($rows[0][3]));
    }

    public function testAdresseJamaisTronqueeHorsDuDomaineDeTest(): void
    {
        $this->database('CREATE TABLE t (id INTEGER PRIMARY KEY, email VARCHAR(14) NOT NULL UNIQUE)');
        $this->assertSame(0, $this->console(['db:fake', '--count=30'])[0]);
        foreach ($this->pdo()->query('SELECT email FROM t')->fetchAll(PDO::FETCH_COLUMN) as $email) {
            $this->assertStringEndsWith('.test', $email);
        }

        $this->database('CREATE TABLE t (id INTEGER PRIMARY KEY, email VARCHAR(5) NOT NULL)', 'court');
        $this->assertSame(3, $this->console(['db:fake'])[0]);
        $this->assertSame(0, (int) $this->pdo('court')->query('SELECT COUNT(*) FROM t')->fetchColumn());
    }

    public function testDeclencheurAnnonce(): void
    {
        $this->database('CREATE TABLE t (id INTEGER PRIMARY KEY, label TEXT NOT NULL); CREATE TABLE log (id INTEGER PRIMARY KEY, label TEXT NOT NULL);
            CREATE TRIGGER trace AFTER INSERT ON t BEGIN INSERT INTO log (label) VALUES (NEW.label); END');

        $schema = \Astral\DbFake\Schema\SqliteSchema::open("{$this->app}/base.sqlite", false);

        $this->assertSame([['table' => 't', 'name' => 'trace']], $schema->triggers());
    }

    public function testLOrdreDesColonnesNeChangePasLesValeurs(): void
    {
        $dumps = [];
        foreach ([
            'un' => 'CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT NOT NULL, title TEXT NOT NULL, slug TEXT NOT NULL, weight INTEGER NOT NULL, refund_reason TEXT NOT NULL DEFAULT \'\')',
            'deux' => 'CREATE TABLE t (id INTEGER PRIMARY KEY, refund_reason TEXT NOT NULL, weight INTEGER NOT NULL, slug TEXT NOT NULL, title TEXT NOT NULL, name TEXT NOT NULL)',
        ] as $base => $sql) {
            $this->database($sql, $base);
            $this->assertSame(0, $this->console(['db:fake', '--count=8', '--seed=9'])[0]);
            $dumps[] = $this->pdo($base)->query('SELECT name, title, slug, weight, refund_reason FROM t ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        }

        $this->assertSame($dumps[0], $dumps[1]);
    }

    public function testTableDeLiaisonPlafonneeAuxCombinaisons(): void
    {
        $this->database('CREATE TABLE a (id INTEGER PRIMARY KEY); CREATE TABLE b (id INTEGER PRIMARY KEY);
            CREATE TABLE a_b (a_id INTEGER NOT NULL REFERENCES a(id), b_id INTEGER NOT NULL REFERENCES b(id), PRIMARY KEY (a_id, b_id))');
        $this->recipe(['tables' => ['a' => ['count' => 2], 'b' => ['count' => 2]]]);

        $this->assertSame(0, $this->console(['db:fake', '--count=50', '--seed=1'])[0]);
        $this->assertSame(4, (int) $this->pdo()->query('SELECT COUNT(*) FROM a_b')->fetchColumn());
    }

    public function testRecette(): void
    {
        $this->database((string) file_get_contents(__DIR__ . '/Fixtures/blog-schema.sql'));
        $this->recipe(['date' => '2026-06-01', 'tables' => [
            'blog_posts' => ['count' => 40, 'columns' => [
                'status' => ['values' => ['published' => 3, 'draft' => 1]],
                'published_at' => ['kind' => 'date', 'null' => 100],
                'excerpt' => ['value' => 'Résumé'],
            ]],
            'blog_comments' => ['skip' => true],
        ]]);

        $this->assertSame(0, $this->console(['db:fake'])[0]);
        $pdo = $this->pdo();
        $this->assertSame(40, (int) $pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status IN ('published','draft') AND excerpt = 'Résumé' AND published_at IS NULL")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM blog_comments')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE created_at > '2026-06-01'")->fetchColumn());
    }

    public function testRecetteInvalideRefusee(): void
    {
        $this->database((string) file_get_contents(__DIR__ . '/Fixtures/blog-schema.sql'));
        foreach ([
            ['autre' => 1],
            ['tables' => ['inconnue' => []]],
            ['tables' => ['users' => ['columns' => ['absente' => ['value' => 1]]]]],
            ['tables' => ['users' => ['columns' => ['name' => ['kind' => 'magie']]]]],
            ['tables' => ['users' => ['columns' => ['name' => ['null' => 50]]]]],
        ] as $recipe) {
            $this->recipe($recipe);
            $this->assertSame(2, $this->console(['db:fake'])[0], (string) json_encode($recipe));
        }
        $this->assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testTableRempliIntacteEtTableSeuleSansParentRefusee(): void
    {
        $pdo = $this->database((string) file_get_contents(__DIR__ . '/Fixtures/blog-schema.sql'));
        $this->assertSame(3, $this->console(['db:fake', '--table=blog_post_tag'])[0]);

        $this->pdo()->exec("INSERT INTO users (name, email, password) VALUES ('A', 'a@b.test', 'x')");
        $this->assertSame(0, $this->console(['db:fake', '--count=5'])[0]);
        $this->assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame(5, (int) $this->pdo()->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn());
    }

    /** @param array<string, mixed> $recipe */
    private function recipe(array $recipe): void
    {
        file_put_contents($this->app . '/config/db-fake.json', json_encode($recipe));
    }

    private function database(string $sql, string $name = 'base'): PDO
    {
        $pdo = $this->pdo($name);
        $pdo->exec($sql);
        file_put_contents(
            $this->app . '/config/database.php',
            "<?php\nreturn ['driver' => 'sqlite', 'database' => " . var_export("{$this->app}/{$name}.sqlite", true) . "];\n",
        );
        // La configuration change d'une base à l'autre dans un même test.
        clearstatcache();
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->app . '/config/database.php', true);
        }

        return $pdo;
    }

    private function pdo(string $name = 'base'): PDO
    {
        $pdo = new PDO("sqlite:{$this->app}/{$name}.sqlite");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    /**
     * @param list<string> $tokens
     * @return array{int, string}
     */
    private function console(array $tokens): array
    {
        $console = (new Console('test'))->setAnsi(false);
        foreach (AbstractCommand::all($this->app) as $command) {
            $console->register($command);
        }

        ob_start();
        $code = $console->run(['astral', ...$tokens]);

        return [$code, (string) ob_get_clean()];
    }
}
