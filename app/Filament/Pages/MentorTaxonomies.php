<?php

namespace App\Filament\Pages;

use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Mentors\MentorProfileCompleteness;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class MentorTaxonomies extends Page
{
    protected static ?string $title = 'Categories';

    protected string $view = 'filament.pages.mentor-taxonomies';

    public string $catalog = 'expertise_areas';

    #[Locked]
    public ?int $categoryId = null;

    public string $name = '';

    #[Url(as: 'expertise_page')]
    public mixed $expertisePage = 1;

    #[Url(as: 'industry_page')]
    public mixed $industryPage = 1;

    #[Url(as: 'support_page')]
    public mixed $supportPage = 1;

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
        $this->statusMessage = null;
        $this->resetValidation();
        $this->dispatch('category-edit');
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

        $pages = [];
        foreach (['expertise_page' => 'expertisePage', 'industry_page' => 'industryPage', 'support_page' => 'supportPage'] as $query => $property) {
            $this->$property = is_scalar($this->$property) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $this->$property)
                ? (int) $this->$property : 1;
            $pages[$query] = $this->$property;
        }

        return ['catalogs' => collect([
            'expertise_areas' => 'expertise_page', 'industry_domains' => 'industry_page', 'support_types' => 'support_page',
        ])->map(fn ($pageName, $table) => DB::table($table)->orderBy('name')->orderBy('id')
            ->paginate(10, ['id', 'name', 'active'], $pageName, $pages[$pageName])
            ->withPath(static::getUrl())->appends(array_diff_key($pages, [$pageName => true])))];
    }
}
