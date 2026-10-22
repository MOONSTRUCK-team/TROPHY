<?php

namespace App\Filament\Pages;

use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Mentors\MentorProfileCompleteness;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class MentorTaxonomies extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.mentor-taxonomies';

    public string $catalog = 'expertise_areas';

    public ?int $categoryId = null;

    public string $name = '';

    #[Locked]
    public ?string $statusMessage = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function saveCategory(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        app(ManageMentorTaxonomy::class)->save(auth()->user(), $this->catalog, $this->categoryId, $this->name, (int) session('credential_version'));
        $this->name = '';
        $this->categoryId = null;
        $this->statusMessage = 'Category saved.';
    }

    public function updatedCatalog(): void
    {
        $this->categoryId = null;
    }

    public function editCategory(string $catalog, int $id): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(array_key_exists($catalog, MentorProfileCompleteness::TAXONOMIES), 422);
        $category = DB::table($catalog)->where('id', $id)->first();
        abort_unless($category, 404);
        $this->catalog = $catalog;
        $this->categoryId = $id;
        $this->name = $category->name;
    }

    public function setActive(string $catalog, int $id, bool $active): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        app(ManageMentorTaxonomy::class)->setActive(auth()->user(), $catalog, $id, $active, (int) session('credential_version'));
        $this->statusMessage = $active ? 'Category activated.' : 'Category deactivated. It is no longer offered for new selections; saved relationships remain.';
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return ['catalogs' => collect(MentorProfileCompleteness::TAXONOMIES)->map(fn ($relation, $table) => DB::table($table)->orderBy('name')->orderBy('id')->get())];
    }
}
