<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CrashLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class CrashLogTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/crash-logs-'.uniqid());
        $this->app->instance(CrashLogger::class, new CrashLogger($this->directory));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_unhandled_exception_is_written_as_text_and_json_with_masked_input(): void
    {
        Route::post('/_crash', fn () => throw new RuntimeException('Galangan meledak'))->name('crash.test');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/_crash', ['name' => 'Tug', 'password' => 'rahasia']);

        $day = now()->format('Y-m-d');
        $text = file_get_contents("{$this->directory}/crash-{$day}.log");
        $entry = json_decode(trim(file_get_contents("{$this->directory}/crash-{$day}.json")), true);

        $this->assertStringContainsString('RuntimeException', $text);
        $this->assertStringContainsString('Galangan meledak', $text);
        $this->assertStringNotContainsString('rahasia', $text);
        $this->assertSame(RuntimeException::class, $entry['exception']);
        $this->assertSame('crash.test', $entry['request']['route']);
        $this->assertSame($user->id, $entry['user']['id']);
        $this->assertSame('Tug', $entry['input']['name']);
        $this->assertSame('********', $entry['input']['password']);
        $this->assertNotEmpty($entry['trace']);
        $this->assertFileExists("{$this->directory}/.htaccess");
    }

    public function test_validation_errors_and_missing_pages_are_not_logged(): void
    {
        $this->get('/halaman-yang-tidak-ada')->assertNotFound();
        $this->post('/login', [])->assertSessionHasErrors();

        $this->assertDirectoryDoesNotExist($this->directory);
    }
}
