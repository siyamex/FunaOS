<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MakeModuleCommand extends Command
{
    protected $signature = 'funaos:make-module {slug : Machine slug e.g. fleet-management} {--category=Operations : Module category}';

    protected $description = 'Scaffold a new FunaOS module implementing ModuleInterface with manifest, controller, and test';

    public function handle(): int
    {
        $slug = Str::slug($this->argument('slug'));
        $studly = Str::studly($slug);
        $category = (string) $this->option('category');
        $baseDir = app_path("Modules/{$studly}");

        if (File::exists($baseDir)) {
            $this->error("Module directory [{$baseDir}] already exists.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists("{$baseDir}/Http/Controllers");
        File::ensureDirectoryExists("{$baseDir}/Models");

        $modulePhp = <<<PHP
<?php

namespace App\Modules\\{$studly};

use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\DTO\ModuleManifest;
use App\Core\ModuleEngine\DTO\NavigationItem;
use App\Core\ModuleEngine\DTO\PermissionDefinition;
use App\Core\Tenancy\Models\Tenant;

final class {$studly}Module implements ModuleInterface
{
    public function slug(): string
    {
        return '{$slug}';
    }

    public function manifest(): ModuleManifest
    {
        return new ModuleManifest(
            slug: '{$slug}',
            name: '{$studly}',
            version: '1.0.0',
            category: '{$category}',
            description: 'Custom FunaOS module for {$studly}.',
            icon: 'blocks',
            isCore: false,
            dependencies: ['core-platform'],
            permissions: [
                new PermissionDefinition('{$slug}.records.view', '{$slug}', 'view', 'View {$studly} records'),
                new PermissionDefinition('{$slug}.records.manage', '{$slug}', 'manage', 'Manage {$studly} records'),
            ],
            navigation: [
                new NavigationItem('{$slug}', '{$studly}', '/{$slug}', 'blocks', '{$category}', '{$slug}.records.view', 95),
            ],
        );
    }

    public function onInstall(Tenant \$tenant): void {}
    public function onEnable(Tenant \$tenant): void {}
    public function onDisable(Tenant \$tenant): void {}
    public function onUninstall(Tenant \$tenant, string \$policy): array { return []; }
}
PHP;

        File::put("{$baseDir}/{$studly}Module.php", $modulePhp);

        $this->info("Scaffolded FunaOS module [{$slug}] at {$baseDir}");
        $this->line("Register App\\Modules\\{$studly}\\{$studly}Module in App\\Core\\CoreServiceProvider::boot().");

        return self::SUCCESS;
    }
}
