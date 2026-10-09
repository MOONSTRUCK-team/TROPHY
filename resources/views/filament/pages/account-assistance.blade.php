<x-filament-panels::page>
<p>Find an account by its current login email. Check the person's identity before changing access. Roles remain fixed.</p>
<form wire:submit="issueRecovery" class="space-y-4">
<label for="targetEmail">Current login email</label><input id="targetEmail" type="email" wire:model="targetEmail" required class="w-full rounded border p-2">
<label class="block"><input type="checkbox" wire:model="identityChecked"> I have checked this person's identity.</label>
<label for="note">Identity check note (optional)</label><textarea id="note" wire:model="note" maxlength="1000" class="w-full rounded border p-2"></textarea>
@if($errors->any())<div role="alert">Please correct the following fields:<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<p>A new recovery link replaces the previous link. It works once within 48 hours; successful recovery ends all existing sessions.</p>
<x-filament::button type="submit" wire:loading.attr="disabled">Create recovery link</x-filament::button>
</form>
@if($recoveryUrl)<div role="status"><p>Copy this private link and share it directly with the person whose identity you checked. It is not sent by the platform.</p><textarea readonly aria-label="Private recovery link" class="w-full rounded border p-2" style="overflow-wrap:anywhere">{{ $recoveryUrl }}</textarea></div>@endif
</x-filament-panels::page>
