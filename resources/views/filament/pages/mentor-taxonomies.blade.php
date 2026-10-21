<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => 'categories'])
    <p>Manage expertise, support offered and the shared industry/domain categories. Deactivation stops new selections; saved relationships are retained.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="['catalog' => 'catalog', 'name' => 'category-name']" />
    <form wire:submit="saveCategory" class="account-form" aria-busy="false" wire:loading.attr="aria-busy">
        <div>
        <label for="catalog">Catalog</label>
        <select id="catalog" wire:model.live="catalog" wire:change="$set('categoryId', null)" @error('catalog') aria-invalid="true" aria-describedby="catalog-error" @enderror>
            <option value="expertise_areas">Expertise areas</option>
            <option value="industry_domains">Industry / domain</option>
            <option value="support_types">Support offered</option>
        </select>
        @error('catalog')<p id="catalog-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
        <label for="category-name">Category name{{ $categoryId ? ' — rename selected category' : ' — add category' }}</label>
        <input id="category-name" type="text" wire:model="name" maxlength="255" required @if($errors->has('name')) aria-invalid="true" aria-describedby="category-name-error" @endif>
        @error('name')<p id="category-name-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveCategory">
            <span wire:loading.remove wire:target="saveCategory">Save category</span>
            <span wire:loading wire:target="saveCategory">Saving category…</span>
        </x-filament::button>
    </form>
    @foreach($catalogs as $table => $categories)
        <section>
            <h2>{{ ['expertise_areas' => 'Expertise areas', 'industry_domains' => 'Industry / domain', 'support_types' => 'Support offered'][$table] }}</h2>
            @if($categories->isEmpty())
                <p>No categories yet. Add a category to make it available for profile completion.</p>
            @else
                <ul>
                    @foreach($categories as $category)
                        <li wire:key="{{ $table }}-{{ $category->id }}">
                            <p>{{ $category->name }} — {{ $category->active ? 'Active' : 'Inactive' }}</p>
                            <div class="mentor-admin-actions">
                            <x-filament::button color="gray" wire:click="editCategory('{{ $table }}', {{ $category->id }})" wire:loading.attr="disabled">Rename category</x-filament::button>
                            <x-filament::button color="gray" wire:click="setActive('{{ $table }}', {{ $category->id }}, {{ $category->active ? 'false' : 'true' }})" wire:loading.attr="disabled">
                                {{ $category->active ? 'Deactivate category' : 'Activate category' }}
                            </x-filament::button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach
    </div>
</x-filament-panels::page>
