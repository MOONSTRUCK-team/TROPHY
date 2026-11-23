<x-filament-panels::page>
    <div class="mentor-admin-content">
    <p>Manage expertise, support offered and the shared industry/domain categories. Deactivation stops new selections; saved relationships are retained.</p>
    <p>Opportunity categories are fixed as Funding, Event and Program. Manage opportunities in the Opportunities section.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="['catalog' => 'catalog', 'name' => 'category-name']" />
    <form x-data @category-edit.window="$nextTick(() => { const input = document.getElementById('category-name'); input.scrollIntoView({ block: 'center', behavior: 'smooth' }); input.focus({ preventScroll: true }); input.select(); })" wire:key="category-editor-{{ $catalog }}-{{ $categoryId ?? 'new' }}" wire:submit="saveCategory" class="account-form" aria-busy="false" wire:loading.attr="aria-busy"><p class="required-note">* Required field</p>
        <x-dropdown id="catalog" label="Catalog" :required="true" wire-model="catalog" :wire-live="true" :selected="$catalog"
            :options="[['id' => 'expertise_areas', 'name' => 'Expertise areas'], ['id' => 'industry_domains', 'name' => 'Industry / domain'], ['id' => 'support_types', 'name' => 'Support offered']]"
            :error="$errors->first('catalog')" />
        <div>
        <label for="category-name">Category name{{ $categoryId ? ' — rename selected category' : ' — add category' }} <x-required-mark /></label>
        <input id="category-name" type="text" wire:model="name" maxlength="255" required @if($errors->has('name')) aria-invalid="true" aria-describedby="category-name-error" @endif>
        @error('name')<p id="category-name-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveCategory">
            <span wire:loading.remove wire:target="saveCategory">Save category</span>
            <span wire:loading wire:target="saveCategory">Saving category…</span>
        </x-filament::button>
    </form>
    @foreach($catalogs as $table => $categories)
        <section class="mentor-category-section" aria-labelledby="{{ $table }}-heading">
            <h2 id="{{ $table }}-heading">{{ ['expertise_areas' => 'Expertise areas', 'industry_domains' => 'Industry / domain', 'support_types' => 'Support offered'][$table] }}</h2>
            @if($categories->total() === 0)
                <p>No categories yet. Add a category to make it available for profile completion.</p>
            @else
                @if($categories->isEmpty())<p>No categories on this page. <a href="{{ $categories->url(1) }}">Return to the first page</a></p>@endif
                <ul class="mentor-category-list">
                    @foreach($categories as $category)
                        <li wire:key="{{ $table }}-{{ $category->id }}">
                            <div class="mentor-category-name"><span>{{ $category->name }}</span><span class="mentor-status-badge">{{ $category->active ? 'Active' : 'Inactive' }}</span></div>
                            <div class="mentor-category-actions">
                            <x-filament::button color="gray" aria-label="Rename category {{ $category->name }}" wire:click="editCategory('{{ $table }}', {{ $category->id }})" wire:loading.attr="disabled">Rename</x-filament::button>
                            <x-filament::button color="gray" :aria-label="($category->active ? 'Deactivate' : 'Activate').' category '.$category->name" wire:click="setActive('{{ $table }}', {{ $category->id }}, {{ $category->active ? 'false' : 'true' }})" wire:loading.attr="disabled">
                                {{ $category->active ? 'Deactivate' : 'Activate' }}
                            </x-filament::button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                {{ $categories->onEachSide(1)->links('components.pagination', ['label' => ['expertise_areas' => 'Expertise area pages', 'industry_domains' => 'Industry / domain pages', 'support_types' => 'Support offered pages'][$table]]) }}
            @endif
        </section>
    @endforeach
    </div>
</x-filament-panels::page>
