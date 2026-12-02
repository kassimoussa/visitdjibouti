<div>
    @php
        $dir = $formLocale === 'ar' ? 'rtl' : 'ltr';
        $req = fn ($locale) => $locale === 'fr' ? ' *' : '';
    @endphp

    <!-- Messages de feedback -->
    @if (session()->has('message'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('message') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- En-tête -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="mb-0">Infos pratiques</h4>
            <p class="text-muted mb-0">
                Contenu de l'écran « Infos pratiques » de l'app mobile (visa, numéros utiles, santé, transports…).
                @if($updatedAt)
                    <br><small>Dernière modification : {{ $updatedAt->format('d/m/Y H:i') }}</small>
                @endif
            </p>
        </div>
        <div class="btn-group" role="group" aria-label="Langue d'édition">
            @foreach($locales as $code => $label)
                <button type="button"
                        class="btn btn-sm {{ $formLocale === $code ? 'btn-primary' : 'btn-outline-primary' }}"
                        wire:click="setFormLocale('{{ $code }}')">
                    {{ strtoupper($code) }}@if($code === 'fr') <span class="text-danger">*</span>@endif
                </button>
            @endforeach
        </div>
    </div>

    <!-- Réglages -->
    <div class="card mb-4">
        <div class="card-header">
            <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Introduction et avertissement ({{ $locales[$formLocale] }})</h6>
        </div>
        <form wire:submit.prevent="saveSettings">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Introduction{{ $req($formLocale) }}</label>
                    <textarea class="form-control @error('settingsForm.'.$formLocale.'.intro') is-invalid @enderror"
                              rows="2" dir="{{ $dir }}"
                              wire:model="settingsForm.{{ $formLocale }}.intro"></textarea>
                    @error('settingsForm.'.$formLocale.'.intro') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="form-label">Avertissement (bas de page){{ $req($formLocale) }}</label>
                    <textarea class="form-control @error('settingsForm.'.$formLocale.'.disclaimer') is-invalid @enderror"
                              rows="3" dir="{{ $dir }}"
                              wire:model="settingsForm.{{ $formLocale }}.disclaimer"></textarea>
                    @error('settingsForm.'.$formLocale.'.disclaimer') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @if($formLocale !== 'fr' && ($errors->has('settingsForm.fr.intro') || $errors->has('settingsForm.fr.disclaimer')))
                    <div class="text-danger small mt-2">Les champs français sont obligatoires (onglet FR).</div>
                @endif
            </div>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary btn-sm">
                    <span wire:loading.remove wire:target="saveSettings"><i class="fas fa-save me-1"></i>Enregistrer</span>
                    <span wire:loading wire:target="saveSettings"><i class="fas fa-spinner fa-spin me-1"></i>Enregistrement…</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Numéros d'urgence -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-phone-alt me-2"></i>Numéros d'urgence</h6>
            <button type="button" class="btn btn-primary btn-sm" wire:click="openNumberModal">
                <i class="fas fa-plus me-1"></i>Ajouter
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 90px;">Ordre</th>
                        <th>Libellé ({{ strtoupper($formLocale) }})</th>
                        <th>Numéro affiché</th>
                        <th>Composable</th>
                        <th>Mis en avant</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($numbers as $number)
                        <tr wire:key="number-{{ $number->id }}" class="{{ $number->is_active ? '' : 'text-muted' }}">
                            <td>
                                <button class="btn btn-sm btn-link p-0 me-1" wire:click="moveNumber({{ $number->id }}, 'up')" @disabled($loop->first) title="Monter"><i class="fas fa-arrow-up"></i></button>
                                <button class="btn btn-sm btn-link p-0" wire:click="moveNumber({{ $number->id }}, 'down')" @disabled($loop->last) title="Descendre"><i class="fas fa-arrow-down"></i></button>
                            </td>
                            <td dir="{{ $dir }}">{{ $number->translated('label', $formLocale) }}</td>
                            <td>{{ $number->number }}</td>
                            <td>{{ $number->tel ?? '—' }}</td>
                            <td>@if($number->emphasize)<i class="fas fa-star text-warning"></i>@endif</td>
                            <td>
                                <button class="btn btn-sm {{ $number->is_active ? 'btn-success' : 'btn-secondary' }}" wire:click="toggleNumber({{ $number->id }})">
                                    {{ $number->is_active ? 'Actif' : 'Inactif' }}
                                </button>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-outline-primary" wire:click="openNumberModal({{ $number->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                                <button class="btn btn-sm btn-outline-danger" wire:click="deleteNumber({{ $number->id }})"
                                        wire:confirm="Supprimer ce numéro d'urgence ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Aucun numéro d'urgence.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Sections et blocs -->
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-list me-2"></i>Sections</h6>
                    <button type="button" class="btn btn-primary btn-sm" wire:click="openSectionModal">
                        <i class="fas fa-plus me-1"></i>Ajouter
                    </button>
                </div>
                <div class="list-group list-group-flush">
                    @forelse($sections as $section)
                        <div wire:key="section-{{ $section->id }}"
                             class="list-group-item d-flex align-items-center gap-2 {{ $selectedSectionId === $section->id ? 'active' : '' }}">
                            <div class="d-flex flex-column">
                                <button class="btn btn-sm btn-link p-0 {{ $selectedSectionId === $section->id ? 'text-white' : '' }}" wire:click="moveSection({{ $section->id }}, 'up')" @disabled($loop->first) title="Monter"><i class="fas fa-chevron-up"></i></button>
                                <button class="btn btn-sm btn-link p-0 {{ $selectedSectionId === $section->id ? 'text-white' : '' }}" wire:click="moveSection({{ $section->id }}, 'down')" @disabled($loop->last) title="Descendre"><i class="fas fa-chevron-down"></i></button>
                            </div>
                            <a href="#" class="flex-grow-1 text-decoration-none {{ $selectedSectionId === $section->id ? 'text-white' : 'text-body' }}"
                               wire:click.prevent="selectSection({{ $section->id }})">
                                <div class="fw-semibold" dir="{{ $dir }}">{{ $section->translated('title', $formLocale) }}</div>
                                <small class="{{ $selectedSectionId === $section->id ? 'text-white-50' : 'text-muted' }}">
                                    {{ $section->slug }} · {{ $icons[$section->icon] ?? $section->icon }} · {{ $section->blocks_count }} bloc(s)
                                    @unless($section->is_active) · <span class="badge bg-secondary">inactive</span>@endunless
                                </small>
                            </a>
                            <div class="btn-group btn-group-sm">
                                <button class="btn {{ $selectedSectionId === $section->id ? 'btn-light' : 'btn-outline-secondary' }}" wire:click="toggleSection({{ $section->id }})" title="{{ $section->is_active ? 'Désactiver' : 'Activer' }}">
                                    <i class="fas {{ $section->is_active ? 'fa-eye' : 'fa-eye-slash' }}"></i>
                                </button>
                                <button class="btn {{ $selectedSectionId === $section->id ? 'btn-light' : 'btn-outline-primary' }}" wire:click="openSectionModal({{ $section->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                                <button class="btn {{ $selectedSectionId === $section->id ? 'btn-light' : 'btn-outline-danger' }}" wire:click="deleteSection({{ $section->id }})"
                                        wire:confirm="Supprimer cette section et tous ses blocs ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    @empty
                        <div class="list-group-item text-center text-muted py-4">Aucune section.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">
                        <i class="fas fa-th-list me-2"></i>Blocs
                        @if($selectedSection) — <span dir="{{ $dir }}">{{ $selectedSection->translated('title', $formLocale) }}</span>@endif
                    </h6>
                    @if($selectedSection)
                        <button type="button" class="btn btn-primary btn-sm" wire:click="openBlockModal">
                            <i class="fas fa-plus me-1"></i>Ajouter un bloc
                        </button>
                    @endif
                </div>
                <div class="card-body">
                    @if(! $selectedSection)
                        <p class="text-center text-muted py-4 mb-0">Sélectionnez ou créez une section.</p>
                    @else
                        @forelse($selectedSection->blocks as $block)
                            <div wire:key="block-{{ $block->id }}" class="border rounded p-3 mb-3 {{ $block->is_active ? '' : 'bg-light text-muted' }}">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="d-flex flex-column">
                                            <button class="btn btn-sm btn-link p-0" wire:click="moveBlock({{ $block->id }}, 'up')" @disabled($loop->first) title="Monter"><i class="fas fa-chevron-up"></i></button>
                                            <button class="btn btn-sm btn-link p-0" wire:click="moveBlock({{ $block->id }}, 'down')" @disabled($loop->last) title="Descendre"><i class="fas fa-chevron-down"></i></button>
                                        </div>
                                        <span class="badge bg-info text-dark">{{ $blockTypes[$block->type] ?? $block->type }}</span>
                                        @if($block->muted)<span class="badge bg-light text-dark border">discret</span>@endif
                                        @unless($block->is_active)<span class="badge bg-secondary">inactif</span>@endunless
                                    </div>
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-outline-secondary" wire:click="toggleBlock({{ $block->id }})" title="{{ $block->is_active ? 'Désactiver' : 'Activer' }}">
                                            <i class="fas {{ $block->is_active ? 'fa-eye' : 'fa-eye-slash' }}"></i>
                                        </button>
                                        <button class="btn btn-outline-primary" wire:click="openBlockModal({{ $block->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-outline-danger" wire:click="deleteBlock({{ $block->id }})"
                                                wire:confirm="Supprimer ce bloc ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                                    </div>
                                </div>

                                <div class="mt-2 small" dir="{{ $dir }}">
                                    @if($title = $block->translated('title', $formLocale))
                                        <div class="fw-semibold">{{ $title }}</div>
                                    @endif
                                    @switch($block->type)
                                        @case('paragraph')
                                            <div style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($block->translated('text', $formLocale), 300) }}</div>
                                            @break
                                        @case('bullets')
                                            @if($intro = $block->translated('intro', $formLocale))<div>{{ $intro }}</div>@endif
                                            <ul class="mb-1">
                                                @foreach($block->items as $item)
                                                    <li>{{ $item->translated('text', $formLocale) }}</li>
                                                @endforeach
                                            </ul>
                                            @if($note = $block->translated('note', $formLocale))<div class="text-muted fst-italic">{{ $note }}</div>@endif
                                            @break
                                        @case('contacts')
                                            @if($address = $block->translated('address', $formLocale))<div class="text-muted">{{ $address }}</div>@endif
                                            @foreach($block->rows as $row)
                                                <div>
                                                    {{ $row->translated('label', $formLocale) }} :
                                                    <span class="{{ $row->emphasize ? 'fw-bold' : '' }}" dir="ltr">{{ $row->number }}</span>
                                                </div>
                                            @endforeach
                                            @break
                                        @case('link')
                                            <i class="fas fa-external-link-alt me-1"></i>{{ $block->translated('label', $formLocale) }}
                                            <span class="text-muted" dir="ltr">({{ $block->url }})</span>
                                            @break
                                    @endswitch
                                </div>
                            </div>
                        @empty
                            <p class="text-center text-muted py-4 mb-0">Aucun bloc dans cette section.</p>
                        @endforelse
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    @if($activeModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" style="background: rgba(0,0,0,0.5);" wire:ignore.self>
            <div class="modal-dialog {{ $activeModal === 'block' ? 'modal-xl' : 'modal-lg' }} modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            @if($activeModal === 'number')
                                {{ $numberForm['id'] ? 'Modifier le numéro d\'urgence' : 'Nouveau numéro d\'urgence' }}
                            @elseif($activeModal === 'section')
                                {{ $sectionForm['id'] ? 'Modifier la section' : 'Nouvelle section' }}
                            @else
                                {{ $blockForm['id'] ? 'Modifier le bloc' : 'Nouveau bloc' }}
                            @endif
                        </h5>
                        <button type="button" class="btn-close" wire:click="closeModal"></button>
                    </div>

                    <form wire:submit.prevent="{{ ['number' => 'saveNumber', 'section' => 'saveSection', 'block' => 'saveBlock'][$activeModal] }}">
                        <div class="modal-body">
                            @if($errors->any())
                                <div class="alert alert-danger py-2">
                                    <ul class="mb-0 small">
                                        @foreach(array_unique($errors->all()) as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <!-- Langue d'édition -->
                            <ul class="nav nav-tabs mb-3">
                                @foreach($locales as $code => $label)
                                    <li class="nav-item">
                                        <button type="button" class="nav-link {{ $formLocale === $code ? 'active' : '' }}"
                                                wire:click="setFormLocale('{{ $code }}')">
                                            {{ $label }}@if($code === 'fr') <span class="text-danger">*</span>@endif
                                        </button>
                                    </li>
                                @endforeach
                            </ul>

                            @if($activeModal === 'number')
                                <div class="mb-3">
                                    <label class="form-label">Libellé ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}</label>
                                    <input type="text" class="form-control" dir="{{ $dir }}" wire:model="numberForm.label.{{ $formLocale }}">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Numéro affiché *</label>
                                        <input type="text" class="form-control @error('numberForm.number') is-invalid @enderror" wire:model="numberForm.number" placeholder="35 38 91">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Numéro composable</label>
                                        <input type="text" class="form-control @error('numberForm.tel') is-invalid @enderror" wire:model="numberForm.tel" placeholder="17 ou +25321453023">
                                        <div class="form-text">Laisser vide si le numéro ne doit pas être appelable.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="numberEmphasize" wire:model="numberForm.emphasize">
                                            <label class="form-check-label" for="numberEmphasize">Mettre en avant</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="numberActive" wire:model="numberForm.is_active">
                                            <label class="form-check-label" for="numberActive">Actif</label>
                                        </div>
                                    </div>
                                </div>
                            @elseif($activeModal === 'section')
                                <div class="mb-3">
                                    <label class="form-label">Titre ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}</label>
                                    <input type="text" class="form-control" dir="{{ $dir }}" wire:model="sectionForm.title.{{ $formLocale }}">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Slug *</label>
                                        <input type="text" class="form-control @error('sectionForm.slug') is-invalid @enderror" wire:model="sectionForm.slug" placeholder="visa">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Icône *</label>
                                        <select class="form-select @error('sectionForm.icon') is-invalid @enderror" wire:model="sectionForm.icon">
                                            @foreach($icons as $key => $label)
                                                <option value="{{ $key }}">{{ $label }} ({{ $key }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="sectionActive" wire:model="sectionForm.is_active">
                                            <label class="form-check-label" for="sectionActive">Active</label>
                                        </div>
                                    </div>
                                </div>
                            @else
                                @php $type = $blockForm['type']; @endphp
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Type *</label>
                                        <select class="form-select" wire:model.live="blockForm.type">
                                            @foreach($blockTypes as $key => $label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6 d-flex align-items-end gap-4">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="blockActive" wire:model="blockForm.is_active">
                                            <label class="form-check-label" for="blockActive">Actif</label>
                                        </div>
                                        @if($type === 'paragraph')
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="blockMuted" wire:model="blockForm.muted">
                                                <label class="form-check-label" for="blockMuted">Texte discret (grisé)</label>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                @if($type !== 'link')
                                    <div class="mb-3">
                                        <label class="form-label">Titre ({{ strtoupper($formLocale) }}) <small class="text-muted">facultatif</small></label>
                                        <input type="text" class="form-control" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.title">
                                    </div>
                                @endif

                                @if($type === 'paragraph')
                                    <div class="mb-3">
                                        <label class="form-label">Texte ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}</label>
                                        <textarea class="form-control" rows="6" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.text"></textarea>
                                        <div class="form-text">Texte brut. Séparez les paragraphes par une ligne vide.</div>
                                    </div>
                                @elseif($type === 'link')
                                    <div class="mb-3">
                                        <label class="form-label">Libellé ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}</label>
                                        <input type="text" class="form-control" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.label">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">URL (https) *</label>
                                        <input type="url" class="form-control @error('blockForm.url') is-invalid @enderror" wire:model="blockForm.url" placeholder="https://…">
                                    </div>
                                @elseif($type === 'bullets')
                                    <div class="mb-3">
                                        <label class="form-label">Introduction ({{ strtoupper($formLocale) }}) <small class="text-muted">facultatif</small></label>
                                        <textarea class="form-control" rows="2" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.intro"></textarea>
                                    </div>
                                    <label class="form-label">Éléments ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}</label>
                                    @foreach($blockForm['items'] as $index => $item)
                                        <div class="input-group mb-2" wire:key="item-{{ $index }}">
                                            <span class="input-group-text">{{ $index + 1 }}</span>
                                            <input type="text" class="form-control @error('blockForm.items.'.$index.'.'.$formLocale) is-invalid @enderror"
                                                   dir="{{ $dir }}" wire:model="blockForm.items.{{ $index }}.{{ $formLocale }}"
                                                   placeholder="{{ $formLocale !== 'fr' ? ($item['fr'] ?? '') : '' }}">
                                            <button type="button" class="btn btn-outline-secondary" wire:click="moveItem({{ $index }}, 'up')" @disabled($loop->first)><i class="fas fa-arrow-up"></i></button>
                                            <button type="button" class="btn btn-outline-secondary" wire:click="moveItem({{ $index }}, 'down')" @disabled($loop->last)><i class="fas fa-arrow-down"></i></button>
                                            <button type="button" class="btn btn-outline-danger" wire:click="removeItem({{ $index }})"><i class="fas fa-times"></i></button>
                                        </div>
                                    @endforeach
                                    <button type="button" class="btn btn-sm btn-outline-primary mb-3" wire:click="addItem">
                                        <i class="fas fa-plus me-1"></i>Ajouter un élément
                                    </button>
                                    <div class="mb-3">
                                        <label class="form-label">Note ({{ strtoupper($formLocale) }}) <small class="text-muted">facultatif</small></label>
                                        <textarea class="form-control" rows="2" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.note"></textarea>
                                    </div>
                                @elseif($type === 'contacts')
                                    <div class="mb-3">
                                        <label class="form-label">Adresse ({{ strtoupper($formLocale) }}) <small class="text-muted">facultatif</small></label>
                                        <input type="text" class="form-control" dir="{{ $dir }}" wire:model="blockForm.fields.{{ $formLocale }}.address">
                                    </div>
                                    <label class="form-label">Lignes</label>
                                    @foreach($blockForm['rows'] as $index => $row)
                                        <div class="border rounded p-2 mb-2" wire:key="row-{{ $index }}">
                                            <div class="row g-2 align-items-center">
                                                <div class="col-md-4">
                                                    <input type="text" class="form-control form-control-sm @error('blockForm.rows.'.$index.'.label.'.$formLocale) is-invalid @enderror"
                                                           dir="{{ $dir }}" wire:model="blockForm.rows.{{ $index }}.label.{{ $formLocale }}"
                                                           placeholder="Libellé ({{ strtoupper($formLocale) }}){{ $req($formLocale) }}">
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="text" class="form-control form-control-sm @error('blockForm.rows.'.$index.'.number') is-invalid @enderror"
                                                           wire:model="blockForm.rows.{{ $index }}.number" placeholder="Numéro affiché *">
                                                </div>
                                                <div class="col-md-2">
                                                    <input type="text" class="form-control form-control-sm @error('blockForm.rows.'.$index.'.tel') is-invalid @enderror"
                                                           wire:model="blockForm.rows.{{ $index }}.tel" placeholder="Composable">
                                                </div>
                                                <div class="col-md-1">
                                                    <div class="form-check" title="Mettre en avant">
                                                        <input class="form-check-input" type="checkbox" id="rowEmph{{ $index }}" wire:model="blockForm.rows.{{ $index }}.emphasize">
                                                        <label class="form-check-label" for="rowEmph{{ $index }}"><i class="fas fa-star text-warning"></i></label>
                                                    </div>
                                                </div>
                                                <div class="col-md-2 text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-secondary" wire:click="moveRow({{ $index }}, 'up')" @disabled($loop->first)><i class="fas fa-arrow-up"></i></button>
                                                        <button type="button" class="btn btn-outline-secondary" wire:click="moveRow({{ $index }}, 'down')" @disabled($loop->last)><i class="fas fa-arrow-down"></i></button>
                                                        <button type="button" class="btn btn-outline-danger" wire:click="removeRow({{ $index }})"><i class="fas fa-times"></i></button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                    <button type="button" class="btn btn-sm btn-outline-primary" wire:click="addRow">
                                        <i class="fas fa-plus me-1"></i>Ajouter une ligne
                                    </button>
                                @endif
                            @endif
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" wire:click="closeModal">Annuler</button>
                            <button type="submit" class="btn btn-primary">
                                <span wire:loading.remove wire:target="saveNumber,saveSection,saveBlock"><i class="fas fa-save me-1"></i>Enregistrer</span>
                                <span wire:loading wire:target="saveNumber,saveSection,saveBlock"><i class="fas fa-spinner fa-spin me-1"></i>Enregistrement…</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
