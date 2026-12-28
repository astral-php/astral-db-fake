<?php

declare(strict_types=1);

namespace Astral\DbFake\Tests;

use Astral\DbFake\Console\AbstractCommand;
use Core\Console\Console;
use PDO;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

#[BackupGlobals(true)]
final class FakeCommandTest extends TestCase
{
    private string $app;
    private string $database;

    protected function setUp(): void
    {
        $_ENV['APP_ENV'] = 'testing';
        $this->app = sys_get_temp_dir() . '/dbfake-' . bin2hex(random_bytes(4));
        mkdir($this->app . '/config', 0700, true);
        $this->database = $this->app . '/base.sqlite';
        $this->pdo()->exec((string) file_get_contents(__DIR__ . '/Fixtures/starter-schema.sql'));
        file_put_contents(
            $this->app . '/config/database.php',
            "<?php\nreturn ['driver' => 'sqlite', 'database' => " . var_export($this->database, true) . "];\n",
        );
    }

    protected function tearDown(): void
    {
        gc_collect_cycles();
        unlink($this->app . '/config/database.php');
        unlink($this->database);
        rmdir($this->app . '/config');
        rmdir($this->app);
    }

    public function testRemplitLesComptesEtPermetLaConnexion(): void
    {
        [$code, $output] = $this->console(['db:fake', '--count=1000']);

        $this->assertSame(0, $code);
        $pdo = $this->pdo();
        $this->assertSame(1000, (int) $pdo->query('SELECT COUNT(DISTINCT email) FROM users')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn());
        $this->assertSame(999, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%.test'")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query(
            'SELECT COUNT(*) FROM users WHERE verification_token IS NOT NULL OR password_reset_token IS NOT NULL OR password_reset_expires_at IS NOT NULL',
        )->fetchColumn());

        $this->assertSame(1, preg_match('/seule fois\) : (\w+)/', $output, $match));
        $hash = $pdo->query("SELECT password FROM users WHERE email = 'admin@demo.test'")->fetchColumn();
        $this->assertTrue(password_verify($match[1], (string) $hash));
    }

    public function testRefuseHorsDeveloppement(): void
    {
        foreach (['production', ''] as $env) {
            $_ENV['APP_ENV'] = $env;

            $this->assertSame(2, $this->console(['db:fake'])[0]);
            $this->assertSame(0, $this->rows());
        }
    }

    public function testNeToucheJamaisUneTableRemplie(): void
    {
        $this->pdo()->exec("INSERT INTO users (name, email, password) VALUES ('A', 'a@b.test', 'x')");

        $this->assertSame(2, $this->console(['db:fake'])[0]);
        $this->assertSame(1, $this->rows());
    }

    public function testToutOuRien(): void
    {
        $this->pdo()->exec("CREATE TRIGGER stop BEFORE INSERT ON users WHEN (SELECT COUNT(*) FROM users) >= 5 BEGIN SELECT RAISE(ABORT, 'x'); END");

        $this->assertSame(1, $this->console(['db:fake'])[0]);
        $this->assertSame(0, $this->rows());
    }

    public function testInspectEtEssaiABlancNEcriventRien(): void
    {
        $this->pdo()->exec('ANALYZE');
        [$code, $output] = $this->console(['db:fake:inspect']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('e-mail en .test', $output);
        $this->assertStringNotContainsString('sqlite_', $output);
        $this->assertSame(0, $this->console(['db:fake', '--dry-run'])[0]);
        $this->assertSame(0, $this->rows());
    }

    public function testColonneObligatoireImpossible(): void
    {
        $this->pdo()->exec('DROP TABLE users');
        $this->pdo()->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY)');
        $this->pdo()->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, team_id INTEGER NOT NULL REFERENCES teams(id))');

        $this->assertSame(3, $this->console(['db:fake', '--table=users'])[0]);
        $this->assertSame(0, $this->rows());
    }

    public function testRefuseUneOptionInconnueOuUneAdresseReelle(): void
    {
        $this->assertSame(2, $this->console(['db:fake', '--vider'])[0]);
        $this->assertSame(2, $this->console(['db:fake', '--admin=moi@exemple.fr'])[0]);
        $this->assertSame(0, $this->rows());
    }

    private function pdo(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->database);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    private function rows(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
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
