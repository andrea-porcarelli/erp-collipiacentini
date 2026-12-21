<div>
    {{-- Lista utenti --}}
    <div class="mb-3 pt-2">
        @if(!empty($users))
            <div class="row g-2 align-items-center mb-1">
                <div class="col-12 col-sm-2 text-field"><label>Nome utente</label></div>
                <div class="col-12 col-sm-3 text-field"><label>Email</label></div>
                <div class="col-12 col-sm-2 text-field"><label>Password</label></div>
                <div class="col-12 col-sm-2 text-field"><label>Ruolo</label></div>
                <div class="col-12 col-sm-2 text-field"><label>Stato account</label></div>
                <div class="col-12 col-sm-1"></div>
            </div>
        @endif

        @foreach($users as $i => $user)
            <div class="user-item py-1" wire:key="partner-user-{{ $user['id'] }}">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-sm-2">
                        <x-input wire:model.live.debounce.300ms="users.{{ $i }}.name"
                                 name="user_name_{{ $user['id'] }}"
                                 placeholder="es. Mario Rossi"
                                 :value="$user['name']" />
                    </div>
                    <div class="col-12 col-sm-3">
                        <x-input wire:model.live.debounce.300ms="users.{{ $i }}.email"
                                 name="user_email_{{ $user['id'] }}"
                                 placeholder="es. mario@example.com"
                                 trailing="fa-envelope" trailing_style="regular"
                                 :value="$user['email']" />
                        @error("users.{$i}.email") <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-sm-2">
                        <x-input wire:model.live.debounce.300ms="users.{{ $i }}.password"
                                 name="user_password_{{ $user['id'] }}"
                                 type="password"
                                 placeholder="Nuova password"
                                 trailing="fa-lock" trailing_style="regular" />
                        @error("users.{$i}.password") <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-sm-2">
                        <x-select wire:model.live="users.{{ $i }}.role"
                                  name="user_role_{{ $user['id'] }}"
                                  required
                                  :options="[
                                      ['id' => 'partner-collaboratore', 'label' => 'Collaboratore'],
                                      ['id' => 'partner-admin',         'label' => 'Proprietario'],
                                  ]"
                                  :value="$user['role']" />
                    </div>
                    <div class="col-12 col-sm-2">
                        <x-select wire:model.live="users.{{ $i }}.is_active"
                                  name="user_is_active_{{ $user['id'] }}"
                                  required
                                  :options="[
                                      ['id' => 1, 'label' => 'Abilitato', 'icon' => 'fa-lock-open'],
                                      ['id' => 0, 'label' => 'Disabilitato', 'icon' => 'fa-lock'],
                                  ]"
                                  leading_style="regular"
                                  :value="(int)$user['is_active']" />
                    </div>
                    <div class="col-12 col-sm-1 d-flex gap-1 align-items-end justify-content-end pb-1">
                        @if($user['is_owner'])
                            <x-icon-button icon="fa-trash" appearance="Disabled" emphasis="Medium" disabled />
                        @else
                            <x-icon-button icon="fa-trash" appearance="Neutral" emphasis="Medium"
                                           x-on:click="$(document).trigger('sweetConfirmTrigger', [{
                                               text: 'Vuoi eliminare questo account?',
                                               title: 'Elimina account',
                                               callback: () => $wire.deleteUser({{ $user['id'] }}),
                                           }])" />
                        @endif
                    </div>
                </div>
            </div>
        @endforeach

        @if(empty($users))
            <p class="text-secondary small mb-0">Nessun account associato.</p>
        @endif
    </div>

    <x-button status="Secondary" emphasis="Medium" size="Medium"
              label="Aggiungi utente" leading="fa-plus"
              :dataset="['bs-toggle' => 'modal', 'bs-target' => '#modal-user-new']" />

    <div class="button-card-absolute">
        <x-button label="Salva modifiche" leading="fa-save"
                  :status="$this->hasDirty ? 'Primary' : 'Disabled'"
                  :emphasis="$this->hasDirty ? 'High' : 'Medium'"
                  :disabled="!$this->hasDirty"
                  w_click="saveAll" />
    </div>

    {{-- Modale Aggiungi utente --}}
    <div wire:ignore.self class="modal" tabindex="-1" id="modal-user-new">
        <div class="modal-dialog" style="width: 640px">
            <div class="modal-content modal-miticko">
                <div class="modal-header">
                    <h1 class="modal-title">Aggiungi utente</h1>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close" wire:click="resetNewUser">
                        <span class="fa-regular fa-times"></span>
                    </button>
                </div>
                <form wire:submit.prevent="createUser">
                    <div class="modal-body w-100">
                        <div class="row g-3">
                            <div class="col-12">
                                <x-input label="Nome utente" wire:model="newUser.name"
                                         name="new_user_name" placeholder="es. Mario Rossi"
                                         :value="$newUser['name']" />
                            </div>
                            <div class="col-12">
                                <x-input label="Email" wire:model="newUser.email"
                                         name="new_user_email" type="email"
                                         placeholder="es. mario@example.com"
                                         trailing="fa-envelope" trailing_style="regular"
                                         required
                                         :value="$newUser['email']" />
                                @error('newUser.email') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <x-input label="Password" wire:model="newUser.password"
                                         name="new_user_password" type="password"
                                         placeholder="Min. 10 caratteri"
                                         trailing="fa-lock" trailing_style="regular"
                                         required
                                         :value="$newUser['password']" />
                                @error('newUser.password') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <x-select label="Ruolo" wire:model="newUser.role"
                                          name="new_user_role" required
                                          :options="[
                                              ['id' => 'partner-collaboratore', 'label' => 'Collaboratore'],
                                              ['id' => 'partner-admin',         'label' => 'Proprietario'],
                                          ]"
                                          :value="$newUser['role']" />
                            </div>
                            <div class="col-12 col-md-6">
                                <x-select label="Stato account" wire:model="newUser.is_active"
                                          name="new_user_is_active" required
                                          :options="[
                                              ['id' => 1, 'label' => 'Abilitato', 'icon' => 'fa-lock-open'],
                                              ['id' => 0, 'label' => 'Disabilitato', 'icon' => 'fa-lock'],
                                          ]"
                                          leading_style="regular"
                                          :value="(int)$newUser['is_active']" />
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <x-button label="Annulla" status="Neutral" emphasis="Low"
                                  :dataset="['bs-dismiss' => 'modal']"
                                  w_click="resetNewUser" />
                        <x-button label="Aggiungi" status="Primary" emphasis="High" type="submit" />
                    </div>
                </form>
            </div>
        </div>
    </div>

    @script
    <script>
        Livewire.on('partner-user-modal-close', () => {
            const el = document.getElementById('modal-user-new');
            if (!el) return;
            const instance = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
            instance.hide();
        });
        Livewire.on('partner-users-notify', ({ type, message }) => {
            if (window.toastr && typeof toastr[type] === 'function') {
                toastr[type](message);
            }
        });
    </script>
    @endscript
</div>
