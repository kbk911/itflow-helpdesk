<?php

use PHPUnit\Framework\TestCase;

final class ForkMigrationsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/fork-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    private function touchFiles(string ...$names): void
    {
        foreach ($names as $name) {
            file_put_contents($this->dir . '/' . $name, "<?php\n");
        }
    }

    public function testListsMatchingFilesInOrder(): void
    {
        $this->touchFiles('F0002_b.php', 'F0001_a.php');

        $files = forkMigrationFiles($this->dir);

        $this->assertSame(['F0001_a', 'F0002_b'], array_keys($files));
        $this->assertSame($this->dir . '/F0001_a.php', $files['F0001_a']);
    }

    public function testIgnoresFilesNotMatchingPattern(): void
    {
        $this->touchFiles('F0002_b.php', 'F0001_a.php', 'README.md', 'F1_x.php', 'F0003_a.php.bak', 'F0004_Bad-Name.php');

        $this->assertSame(['F0001_a', 'F0002_b'], array_keys(forkMigrationFiles($this->dir)));
    }

    public function testMissingDirectoryGivesNoFiles(): void
    {
        $this->assertSame([], forkMigrationFiles($this->dir . '/nope'));
    }

    public function testSkipsApplied(): void
    {
        $files = ['F0001_a' => '/x/F0001_a.php', 'F0002_b' => '/x/F0002_b.php'];

        $this->assertSame(['F0002_b' => '/x/F0002_b.php'], forkPendingMigrations($files, ['F0001_a']));
    }

    public function testStopsAtFirstFailure(): void
    {
        $pending = ['F0001_a' => 'a', 'F0002_b' => 'b', 'F0003_c' => 'c'];
        $ran = [];
        $recorded = [];

        $result = forkApplyMigrations(
            $pending,
            function (string $name, string $path) use (&$ran) {
                $ran[] = $name;
                if ($name === 'F0002_b') {
                    throw new RuntimeException('boom');
                }
            },
            function (string $name) use (&$recorded) {
                $recorded[] = $name;
            }
        );

        $this->assertSame(['F0001_a'], $result['applied']);
        $this->assertStringContainsString('F0002_b', $result['error']);
        $this->assertStringContainsString('boom', $result['error']);
        $this->assertSame(['F0001_a'], $recorded);
        $this->assertSame(['F0001_a', 'F0002_b'], $ran);
    }

    public function testAllAppliedHasNoError(): void
    {
        $result = forkApplyMigrations(['F0001_a' => 'a'], fn () => null, fn () => null);

        $this->assertSame(['applied' => ['F0001_a'], 'error' => null], $result);
    }
}
