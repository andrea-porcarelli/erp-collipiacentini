@props(['model'])

{{-- Lista utenti --}}
<div id="users-list" class="mb-3 pt-2">
    @if($model->users->isNotEmpty())
        <div class="row g-2 align-items-center mb-1">
            <div class="col-12 col-sm-2 text-field"><label>Nome utente</label></div>
            <div class="col-12 col-sm-3 text-field"><label>Email</label></div>
            <div class="col-12 col-sm-2 text-field"><label>Password</label></div>
            <div class="col-12 col-sm-2 text-field"><label>Ruolo</label></div>
            <div class="col-12 col-sm-2 text-field"><label>Stato account</label></div>
            <div class="col-12 col-sm-1"></div>
        </div>
    @endif

    @foreach($model->users as $user)
        @php($isOwner = $user->hasRole('partner-admin'))
        <div class="user-item py-1" data-id="{{ $user->id }}" data-is-owner="{{ $isOwner ? '1' : '0' }}">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-sm-2">
                    <x-input name="name" placeholder="es. Mario Rossi" :model="$user" />
                </div>
                <div class="col-12 col-sm-3">
                    <x-input name="email" placeholder="es. mario@example.com" :model="$user" trailing="fa-envelope" trailing_style="regular" />
                </div>
                <div class="col-12 col-sm-2">
                    <x-input name="password" type="password" placeholder="Nuova password" trailing="fa-lock" trailing_style="regular" />
                </div>
                <div class="col-12 col-sm-2">
                    <x-select name="role" required :options="[['id' => 'partner-collaboratore', 'label' => 'Collaboratore'],['id' => 'partner-admin', 'label' => 'Proprietario']]" :value="$user->roles->pluck('name')->first()" />
                </div>
                <div class="col-12 col-sm-2">
                    <x-select name="is_active" required :options="[['id' => 1, 'label' => 'Abilitato'],['id' => 0, 'label' => 'Disabilitato']]" leading="fa-lock-open" leading_style="regular" :model="$user" />
                </div>
                <div class="col-12 col-sm-1 d-flex gap-1 align-items-end justify-content-end pb-1">
                    <x-button class="btn-user-delete" :status="$isOwner ? 'Disabled' : 'Neutral'" size="Medium" emphasis="Medium" leading="fa-regular fa-trash-can icon" :disabled="$isOwner" />
                </div>
            </div>
        </div>
    @endforeach

    @if($model->users->isEmpty())
        <p class="text-secondary small mb-0" id="users-empty">Nessun account associato.</p>
    @endif
</div>
