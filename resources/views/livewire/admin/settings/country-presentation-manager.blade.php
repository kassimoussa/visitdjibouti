<div>
    @php
        $dir = $formLocale === 'ar' ? 'rtl' : 'ltr';
        $req = fn ($locale) => $locale === 'fr' ? ' *' : '';
        $L = strtoupper($formLocale);
        $photoLabel = fn ($p) => $p->slug.' — '.$p->author.($p->media ? '' : ' (sans fichier)');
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
            <h4 class="mb-0">Présentation du pays</h4>
            <p class="text-muted mb-0">
                Carte de l'accueil et page « Présentation du pays » de l'app mobile.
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

    <!-- Carte, en-tête, titres -->
    <div class="card mb-4">
        <div class="card-header">
            <h6 class="mb-0"><i class="fas fa-id-card me-2"></i>Carte d'accueil, en-tête et titres ({{ $locales[$formLocale] }})</h6>
        </div>
        <form wire:submit.prevent="saveSettings">
            <div class="card-body">
                @if($errors->hasAny(array_merge(['cardPhotoId', 'heroPhotoId'], array_map(fn ($f) => 'settingsForm.fr.'.$f, \App\Models\CountryPresentationSetting::REQUIRED_FIELDS))))
                    <div class="alert alert-danger py-2 small">
                        @foreach(array_unique($errors->all()) as $error)<div>{{ $error }}</div>@endforeach
                    </div>
                @endif

                <div class="row g-4">
                    <div class="col-lg-6">
                        <h6 class="text-muted text-uppercase small">Carte sur l'accueil</h6>
                        <div class="mb-2">
                            <label class="form-label">Titre{{ $req($formLocale) }}</label>
                            <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.card_title">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Sous-titre{{ $req($formLocale) }}</label>
                            <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.card_subtitle">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Texte d'accroche{{ $req($formLocale) }}</label>
                            <textarea class="form-control" rows="2" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.card_teaser"></textarea>
                        </div>
                        <div>
                            <label class="form-label">Photo *</label>
                            <select class="form-select @error('cardPhotoId') is-invalid @enderror" wire:model="cardPhotoId">
                                <option value="">— Choisir —</option>
                                @foreach($photos as $photo)
                                    <option value="{{ $photo->id }}">{{ $photoLabel($photo) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <h6 class="text-muted text-uppercase small">En-tête de la page</h6>
                        <div class="mb-2">
                            <label class="form-label">Titre{{ $req($formLocale) }}</label>
                            <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.hero_title">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Sous-titre{{ $req($formLocale) }}</label>
                            <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.hero_subtitle">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Photo *</label>
                            <select class="form-select @error('heroPhotoId') is-invalid @enderror" wire:model="heroPhotoId">
                                <option value="">— Choisir —</option>
                                @foreach($photos as $photo)
                                    <option value="{{ $photo->id }}">{{ $photoLabel($photo) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <h6 class="text-muted text-uppercase small">Titres</h6>
                        <div class="mb-2">
                            <label class="form-label">« Djibouti en chiffres »{{ $req($formLocale) }}</label>
                            <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.facts_title">
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label">« Crédits photos »{{ $req($formLocale) }}</label>
                                <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.credits_title">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Source des photos <small class="text-muted">facultatif</small></label>
                                <input type="text" class="form-control" dir="{{ $dir }}" wire:model="settingsForm.{{ $formLocale }}.credits_source">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary btn-sm">
                    <span wire:loading.remove wire:target="saveSettings"><i class="fas fa-save me-1"></i>Enregistrer</span>
                    <span wire:loading wire:target="saveSettings"><i class="fas fa-spinner fa-spin me-1"></i>Enregistrement…</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Chiffres clés -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Chiffres clés</h6>
            <button type="button" class="btn btn-primary btn-sm" wire:click="openFactModal"><i class="fas fa-plus me-1"></i>Ajouter</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 90px;">Ordre</th>
                        <th>Icône</th>
                        <th>Libellé ({{ $L }})</th>
                        <th>Valeur ({{ $L }})</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($facts as $fact)
                        <tr wire:key="fact-{{ $fact->id }}" class="{{ $fact->is_active ? '' : 'text-muted' }}">
                            <td>
                                <button class="btn btn-sm btn-link p-0 me-1" wire:click="moveFact({{ $fact->id }}, 'up')" @disabled($loop->first) title="Monter"><i class="fas fa-arrow-up"></i></button>
                                <button class="btn btn-sm btn-link p-0" wire:click="moveFact({{ $fact->id }}, 'down')" @disabled($loop->last) title="Descendre"><i class="fas fa-arrow-down"></i></button>
                            </td>
                            <td><code>{{ $fact->icon }}</code></td>
                            <td dir="{{ $dir }}">{{ $fact->translated('label', $formLocale) }}</td>
                            <td dir="{{ $dir }}">{{ $fact->translated('value', $formLocale) }}</td>
                            <td>
                                <button class="btn btn-sm {{ $fact->is_active ? 'btn-success' : 'btn-secondary' }}" wire:click="toggleFact({{ $fact->id }})">
                                    {{ $fact->is_active ? 'Actif' : 'Inactif' }}
                                </button>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-outline-primary" wire:click="openFactModal({{ $fact->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                                <button class="btn btn-sm btn-outline-danger" wire:click="deleteFact({{ $fact->id }})" wire:confirm="Supprimer ce chiffre clé ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Aucun chiffre clé.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Sections -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-align-left me-2"></i>Sections</h6>
            <button type="button" class="btn btn-primary btn-sm" wire:click="openSectionModal"><i class="fas fa-plus me-1"></i>Ajouter</button>
        </div>
        <div class="list-group list-group-flush">
            @forelse($sections as $section)
                <div wire:key="section-{{ $section->id }}" class="list-group-item {{ $section->is_active ? '' : 'bg-light text-muted' }}">
                    <div class="d-flex align-items-start gap-2">
                        <div class="d-flex flex-column">
                            <button class="btn btn-sm btn-link p-0" wire:click="moveSection({{ $section->id }}, 'up')" @disabled($loop->first) title="Monter"><i class="fas fa-chevron-up"></i></button>
                            <button class="btn btn-sm btn-link p-0" wire:click="moveSection({{ $section->id }}, 'down')" @disabled($loop->last) title="Descendre"><i class="fas fa-chevron-down"></i></button>
                        </div>
                        <div class="flex-grow-1" dir="{{ $dir }}">
                            <div class="fw-semibold">{{ $section->translated('title', $formLocale) }}</div>
                            <small class="text-muted" dir="ltr">
                                {{ $section->slug }} · <code>{{ $section->icon }}</code> · {{ $section->photos->count() }} photo(s)
                                @if($section->photos->isNotEmpty()) : {{ $section->photos->pluck('slug')->implode(', ') }}@endif
                                @unless($section->is_active) · <span class="badge bg-secondary">inactive</span>@endunless
                            </small>
                            <div class="small mt-1" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($section->translated('body', $formLocale), 220) }}</div>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-secondary" wire:click="toggleSection({{ $section->id }})" title="{{ $section->is_active ? 'Désactiver' : 'Activer' }}">
                                <i class="fas {{ $section->is_active ? 'fa-eye' : 'fa-eye-slash' }}"></i>
                            </button>
                            <button class="btn btn-outline-primary" wire:click="openSectionModal({{ $section->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                            <button class="btn btn-outline-danger" wire:click="deleteSection({{ $section->id }})" wire:confirm="Supprimer cette section ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-4">Aucune section.</div>
            @endforelse
        </div>
    </div>

    <!-- Photos -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-images me-2"></i>Photos et crédits</h6>
            <button type="button" class="btn btn-primary btn-sm" wire:click="openPhotoModal"><i class="fas fa-upload me-1"></i>Ajouter une photo</button>
        </div>
        <div class="card-body">
            <div class="row g-3">
                @forelse($photos as $photo)
                    <div class="col-sm-6 col-lg-4 col-xl-3" wire:key="photo-{{ $photo->id }}">
                        <div class="border rounded h-100 d-flex flex-column">
                            @if($photo->media)
                                <img src="{{ $photo->media->thumbnail_url }}" alt="{{ $photo->slug }}" class="rounded-top" style="width: 100%; height: 140px; object-fit: cover;">
                            @else
                                <div class="bg-light text-muted d-flex align-items-center justify-content-center rounded-top" style="height: 140px;">
                                    <span><i class="fas fa-exclamation-triangle me-1"></i>Fichier manquant</span>
                                </div>
                            @endif
                            <div class="p-2 small flex-grow-1">
                                <div class="fw-semibold">{{ $photo->slug }}</div>
                                <div>{{ $photo->author }} · {{ $photo->license }}</div>
                                <a href="{{ $photo->source_url }}" target="_blank" rel="noopener" class="text-truncate d-block">{{ $photo->source_url }}</a>
                                <div class="text-muted">
                                    @if($photo->id == $cardPhotoId)<span class="badge bg-info text-dark">carte</span>@endif
                                    @if($photo->id == $heroPhotoId)<span class="badge bg-info text-dark">en-tête</span>@endif
                                    @foreach($photo->sections as $s)<span class="badge bg-light text-dark border">{{ $s->slug }}</span>@endforeach
                                </div>
                            </div>
                            <div class="p-2 pt-0 text-end">
                                <button class="btn btn-sm btn-outline-primary" wire:click="openPhotoModal({{ $photo->id }})" title="Modifier"><i class="fas fa-edit"></i></button>
                                <button class="btn btn-sm btn-outline-danger" wire:click="deletePhoto({{ $photo->id }})" wire:confirm="Retirer cette photo de la présentation ?" title="Supprimer"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-center text-muted py-4 mb-0">Aucune photo.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modals -->
    @if($activeModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" style="background: rgba(0,0,0,0.5);" wire:ignore.self>
            <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            @if($activeModal === 'fact')
                                {{ $factForm['id'] ? 'Modifier le chiffre clé' : 'Nouveau chiffre clé' }}
                            @elseif($activeModal === 'section')
                                {{ $sectionForm['id'] ? 'Modifier la section' : 'Nouvelle section' }}
                            @else
                                {{ $photoForm['id'] ? 'Modifier la photo' : 'Nouvelle photo' }}
                            @endif
                        </h5>
                        <button type="button" class="btn-close" wire:click="closeModal"></button>
                    </div>

                    <form wire:submit.prevent="{{ ['fact' => 'saveFact', 'section' => 'saveSection', 'photo' => 'savePhoto'][$activeModal] }}">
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

                            @if($activeModal !== 'photo')
                                <ul class="nav nav-tabs mb-3">
                                    @foreach($locales as $code => $label)
                                        <li class="nav-item">
                                            <button type="button" class="nav-link {{ $formLocale === $code ? 'active' : '' }}" wire:click="setFormLocale('{{ $code }}')">
                                                {{ $label }}@if($code === 'fr') <span class="text-danger">*</span>@endif
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if($activeModal === 'fact')
                                <div class="row g-3">
                                    <div class="col-md-7">
                                        <label class="form-label">Libellé ({{ $L }}){{ $req($formLocale) }}</label>
                                        <input type="text" class="form-control" dir="{{ $dir }}" wire:model="factForm.label.{{ $formLocale }}" placeholder="Superficie">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">Valeur ({{ $L }}){{ $req($formLocale) }}</label>
                                        <input type="text" class="form-control" dir="{{ $dir }}" wire:model="factForm.value.{{ $formLocale }}" placeholder="23 200 km²">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">Slug *</label>
                                        <input type="text" class="form-control @error('factForm.slug') is-invalid @enderror" wire:model="factForm.slug" placeholder="area">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">Icône *</label>
                                        <select class="form-select @error('factForm.icon') is-invalid @enderror" wire:model="factForm.icon">
                                            @foreach($factIcons as $key => $label)
                                                <option value="{{ $key }}">{{ $label }} ({{ $key }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="factActive" wire:model="factForm.is_active">
                                            <label class="form-check-label" for="factActive">Actif</label>
                                        </div>
                                    </div>
                                </div>
                            @elseif($activeModal === 'section')
                                <div class="mb-3">
                                    <label class="form-label">Titre ({{ $L }}){{ $req($formLocale) }}</label>
                                    <input type="text" class="form-control" dir="{{ $dir }}" wire:model="sectionForm.title.{{ $formLocale }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Texte ({{ $L }}){{ $req($formLocale) }}</label>
                                    <textarea class="form-control" rows="8" dir="{{ $dir }}" wire:model="sectionForm.body.{{ $formLocale }}"></textarea>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-5">
                                        <label class="form-label">Slug *</label>
                                        <input type="text" class="form-control @error('sectionForm.slug') is-invalid @enderror" wire:model="sectionForm.slug" placeholder="lakes-and-islands">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">Icône *</label>
                                        <select class="form-select @error('sectionForm.icon') is-invalid @enderror" wire:model="sectionForm.icon">
                                            @foreach($sectionIcons as $key => $label)
                                                <option value="{{ $key }}">{{ $label }} ({{ $key }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="sectionActive" wire:model="sectionForm.is_active">
                                            <label class="form-check-label" for="sectionActive">Active</label>
                                        </div>
                                    </div>
                                    @foreach($sectionForm['photo_ids'] as $i => $value)
                                        <div class="col-md-6" wire:key="section-photo-{{ $i }}">
                                            <label class="form-label">Photo {{ $i + 1 }} <small class="text-muted">facultatif</small></label>
                                            <select class="form-select @error('sectionForm.photo_ids.'.$i) is-invalid @enderror" wire:model="sectionForm.photo_ids.{{ $i }}">
                                                <option value="">— Aucune —</option>
                                                @foreach($photos as $photo)
                                                    <option value="{{ $photo->id }}">{{ $photoLabel($photo) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Fichier {{ ($photoForm['id'] && $photoForm['has_file']) ? '(laisser vide pour garder l\'actuel)' : '*' }}</label>
                                        <input type="file" class="form-control @error('upload') is-invalid @enderror" wire:model="upload" accept="image/jpeg,image/png,image/webp">
                                        <div class="form-text">JPG, PNG ou WebP, 20 Mo max. Traité par la médiathèque (miniature et version moyenne WebP).</div>
                                        <div wire:loading wire:target="upload" class="small text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Envoi…</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Slug *</label>
                                        <input type="text" class="form-control @error('photoForm.slug') is-invalid @enderror" wire:model="photoForm.slug" placeholder="lake-assal">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Auteur *</label>
                                        <input type="text" class="form-control @error('photoForm.author') is-invalid @enderror" wire:model="photoForm.author">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Licence *</label>
                                        <input type="text" class="form-control @error('photoForm.license') is-invalid @enderror" wire:model="photoForm.license" placeholder="CC BY-SA 4.0" list="cp-licenses">
                                        <datalist id="cp-licenses">
                                            <option value="CC BY 3.0"><option value="CC BY 4.0"><option value="CC BY-SA 3.0"><option value="CC BY-SA 4.0"><option value="CC0"><option value="Domaine public">
                                        </datalist>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label">Lien vers la page d'origine *</label>
                                        <input type="url" class="form-control @error('photoForm.source_url') is-invalid @enderror" wire:model="photoForm.source_url" placeholder="https://commons.wikimedia.org/wiki/File:…">
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" wire:click="closeModal">Annuler</button>
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="upload,saveFact,saveSection,savePhoto">
                                <span wire:loading.remove wire:target="saveFact,saveSection,savePhoto"><i class="fas fa-save me-1"></i>Enregistrer</span>
                                <span wire:loading wire:target="saveFact,saveSection,savePhoto"><i class="fas fa-spinner fa-spin me-1"></i>Enregistrement…</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
