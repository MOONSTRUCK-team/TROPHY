<x-filament-panels::page>
<p>Find an account by its current login email. Check the person's identity before changing access. Roles remain fixed.</p>
<form wire:submit="issueRecovery" class="assistance-form grid gap-6"><p class="required-note">* Required field</p>
<label for="targetEmail">Current login email <x-required-mark /></label><input id="targetEmail" type="email" wire:model="targetEmail" required class="w-full rounded border p-2">
<label class="flex items-start gap-2"><input type="checkbox" wire:model="identityChecked" required> I have checked this person's identity. <x-required-mark /></label>
<label for="note">Identity check note (optional)</label><textarea id="note" wire:model="note" maxlength="1000" class="w-full rounded border p-2"></textarea>
@if($errors->any())<div role="alert">Please correct the following fields:<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<p>A new recovery link replaces the previous link. It works once within 48 hours; successful recovery ends all existing sessions.</p>
<x-filament::button class="justify-self-start" type="submit" wire:loading.attr="disabled">Create recovery link</x-filament::button>
<label for="newEmail" class="block">New login email (required for email correction) <x-required-mark /></label><input id="newEmail" type="email" wire:model="newEmail" class="w-full rounded border p-2">
<p>Changing login email ends all sessions and recovery links. The person's role and private contact email stay unchanged.</p>
<x-filament::button class="justify-self-start" type="button" wire:click="changeLoginEmail" wire:loading.attr="disabled">Change login email</x-filament::button>
</form>
@if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
@if($recoveryUrl)<div role="status" class="assistance-output"><p>Copy this private link and share it directly with the person whose identity you checked. It is not sent by the platform.</p><textarea readonly aria-label="Private recovery link" class="w-full rounded border p-2" style="overflow-wrap:anywhere">{{ $recoveryUrl }}</textarea></div>@endif
</x-filament-panels::page>
