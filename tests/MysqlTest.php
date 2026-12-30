<?php

declare(strict_types=1);

namespace Astral\DbFake\Tests;

use Astral\DbFake\Console\AbstractCommand;
use Core\Console\Console;
use PDO;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sur un MySQL local (DBFAKE_MYSQL_HOST, _PORT, _USER, _PASSWORD) ; ignoré s'il est absent.
 * Ne crée et ne supprime que ses propres bases « dbfake_test_… ».
 */
#[BackupGlobals(true)]
final class MysqlTest extends TestCase
{
    private PDO $server;
    private string $app;
    private string $database;

    protected function setUp(): void
    {
        $_ENV['APP_ENV'] = 'testing';
        try {
            $this->server = $this->connect();
        } catch (\PDOException) {
            $this->markTestSkipped('MySQL indisponible.');
        }
        $this->database = 'dbfake_test_' . bin2hex(random_bytes(5));
        $this->server->exec("CREATE DATABASE `{$this->database}` CHARACTER SET utf8mb4");
        $this->app = sys_get_temp_dir() . '/' . $this->database;
        mkdir($this->app . '/config', 0700, true);
        file_put_contents($this->app . '/config/database.php', "<?php\nreturn " . var_export(
            ['driver' => 'mysql', 'database' => $this->database] + $this->settings(),
            true,
        ) . ";\n");
    }

    protected function tearDown(): void
    {
        if (!isset($this->database)) {
            return;
        }
        $this->server->exec("DROP DATABASE IF EXISTS `{$this->database}`");
        array_map(unlink(...), glob($this->app . '/config/*'));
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
        $this->load((string) file_get_contents(__DIR__ . "/Fixtures/{$name}-schema-mysql.sql"));

        [$code, $output] = $this->console(['db:fake', '--count=30', '--seed=7']);

        $this->assertSame(0, $code, $output);
        $pdo = $this->connect($this->database);
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $rows = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
            $technical = in_array($table, ['migrations', 'jobs', 'failed_jobs', 'remember_tokens'], true);
            $this->assertSame($technical ? 0 : 30, $rows, $table);
        }
        foreach ($pdo->query(
            "SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = '{$this->database}' AND REFERENCED_TABLE_NAME IS NOT NULL",
        )->fetchAll(PDO::FETCH_ASSOC) as $key) {
            $orphans = "SELECT COUNT(*) FROM `{$key['t']}` WHERE `{$key['c']}` IS NOT NULL AND `{$key['c']}` NOT IN (SELECT `{$key['rc']}` FROM `{$key['rt']}`)";
            $this->assertSame(0, (int) $pdo->query($orphans)->fetchColumn());
        }
    }

    public function testEnumDecimalJsonEtCycle(): void
    {
        $this->load("CREATE TABLE things (id INT AUTO_INCREMENT PRIMARY KEY, kind ENUM('a','l''b') NOT NULL, price DECIMAL(4,2) NOT NULL,
            meta JSON NOT NULL, flag TINYINT(1) NOT NULL, first_part_id INT NULL);
            CREATE TABLE parts (id INT AUTO_INCREMENT PRIMARY KEY, thing_id INT NOT NULL, FOREIGN KEY (thing_id) REFERENCES things(id))");

        [$code, $output] = $this->console(['db:fake', '--count=40']);

        $this->assertSame(0, $code, $output);
        $pdo = $this->connect($this->database);
        $this->assertSame(40, (int) $pdo->query("SELECT COUNT(*) FROM things WHERE kind IN ('a','l''b') AND flag IN (0,1) AND price <= 99.99")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM things t JOIN parts p ON p.id = t.first_part_id WHERE p.thing_id <> t.id')->fetchColumn());
    }

    public function testCasLimitesEtTypesEtroits(): void
    {
        $this->load("CREATE TABLE t (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(40) NOT NULL, title VARCHAR(20) CHARACTER SET utf8mb3 NOT NULL,
            body TEXT, born_on DATE NOT NULL, at_time TIME NOT NULL, season YEAR NOT NULL, price_cents SMALLINT NOT NULL)");

        [$code, $output] = $this->console(['db:fake', '--count=200', '--edge-cases']);

        $this->assertSame(0, $code, $output);
        $pdo = $this->connect($this->database);
        $this->assertSame(40, (int) $pdo->query('SELECT CHAR_LENGTH(name) FROM t WHERE id = 2')->fetchColumn());
        $this->assertStringContainsString('🚀', (string) $pdo->query('SELECT name FROM t WHERE id = 4')->fetchColumn());
    }

    public function testToutOuRienEtTableSansTransaction(): void
    {
        $this->load('CREATE TABLE a (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(40) NOT NULL);
            CREATE TABLE b (id INT AUTO_INCREMENT PRIMARY KEY, a_id INT NOT NULL, n INT NOT NULL CHECK (n < 0))');
        $this->assertSame(1, $this->console(['db:fake'])[0]);
        $this->assertSame(0, (int) $this->connect($this->database)->query('SELECT COUNT(*) FROM a')->fetchColumn());

        $this->load('DROP TABLE b; CREATE TABLE b (id INT AUTO_INCREMENT PRIMARY KEY) ENGINE=MyISAM');
        $this->assertSame(2, $this->console(['db:fake'])[0]);
    }

    /** @return array{host: string, port: int, username: string, password: string} */
    private function settings(): array
    {
        return [
            'host' => getenv('DBFAKE_MYSQL_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('DBFAKE_MYSQL_PORT') ?: 3306),
            'username' => getenv('DBFAKE_MYSQL_USER') ?: 'root',
            'password' => getenv('DBFAKE_MYSQL_PASSWORD') ?: '',
        ];
    }

    private function connect(?string $database = null): PDO
    {
        $s = $this->settings();

        return new PDO(
            "mysql:host={$s['host']};port={$s['port']};charset=utf8mb4" . ($database === null ? '' : ";dbname={$database}"),
            $s['username'],
            $s['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
        );
    }

    private function load(string $sql): void
    {
        $pdo = $this->connect($this->database);
        $pdo->exec('SET SESSION foreign_key_checks = 0');
        // Sans les commentaires ni les lignes témoins des fixtures.
        $sql = (string) preg_replace('/^(--|INSERT ).*$/m', '', $sql);
        foreach (array_filter(array_map(trim(...), explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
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
