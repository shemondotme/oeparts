@php
    $kindIcon = fn (?string $k) => match ($k) {
        'video' => 'heroicon-o-film',
        'archive' => 'heroicon-o-archive-box',
        'image' => 'heroicon-o-photo',
        default => 'heroicon-o-document-text',
    };
    $human = function (?int $bytes): string {
        $bytes = (int) $bytes;
        if ($bytes >= 1048576) return round($bytes / 1048576, 1).' MB';
        if ($bytes >= 1024) return round($bytes / 1024).' KB';
        return $bytes.' B';
    };
    $uploadConfig = app(\App\Services\MediaUploadService::class)->clientConfig();
@endphp

<x-filament-panels::page>
    <style>
        .ml { --ml-surface: var(--color-bg-surface, #fff); --ml-inset: var(--color-bg-inset, #f3f4f6); --ml-border: var(--color-border-subtle, #e5e7eb); --ml-text: var(--color-text-primary, #111827); --ml-muted: var(--color-text-muted, #6b7280); --ml-accent: var(--primary-600, #4f46e5); --ml-danger: var(--danger-600, #dc2626); color: var(--ml-text); }
        .ml * { box-sizing: border-box; }
        .ml-shell { display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 1rem; align-items: start; }
        @media (max-width: 900px) { .ml-shell { grid-template-columns: 1fr; } }
        .ml-panel { background: var(--ml-surface); border: 1px solid var(--ml-border); border-radius: .85rem; }
        .ml-side { padding: .6rem; position: sticky; top: 4.5rem; max-height: calc(100vh - 6rem); overflow: auto; }
        .ml-side-head { display: flex; align-items: center; justify-content: space-between; padding: .25rem .4rem .5rem; font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--ml-muted); }
        .ml-tree { display: flex; align-items: center; gap: .4rem; width: 100%; padding: .38rem .5rem; border-radius: .5rem; font-size: .85rem; text-align: left; cursor: pointer; background: transparent; border: 0; color: var(--ml-text); }
        .ml-tree:hover { background: var(--ml-inset); }
        .ml-tree.is-active { background: color-mix(in srgb, var(--ml-accent) 14%, transparent); color: var(--ml-accent); font-weight: 600; }
        .ml-tree.is-drop { outline: 2px dashed var(--ml-accent); outline-offset: -2px; }
        .ml-tree .n { margin-left: auto; font-size: .7rem; color: var(--ml-muted); }
        .ml-ico { width: 1.05rem; height: 1.05rem; flex: none; }
        .ml-main { padding: .9rem; min-height: 22rem; position: relative; }
        .ml-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .8rem; }
        .ml-input, .ml-select { background: var(--ml-inset); border: 1px solid var(--ml-border); border-radius: .55rem; padding: .42rem .65rem; font-size: .85rem; color: var(--ml-text); }
        .ml-input { min-width: 12rem; flex: 1 1 14rem; }
        .ml-btn { display: inline-flex; align-items: center; gap: .35rem; padding: .42rem .8rem; border-radius: .55rem; font-size: .82rem; font-weight: 600; border: 1px solid var(--ml-border); background: var(--ml-surface); color: var(--ml-text); cursor: pointer; }
        .ml-btn:hover { background: var(--ml-inset); }
        .ml-btn.primary { background: var(--ml-accent); border-color: var(--ml-accent); color: #fff; }
        .ml-btn.primary:hover { filter: brightness(1.08); }
        .ml-btn.danger { color: var(--ml-danger); }
        .ml-crumbs { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem; font-size: .85rem; margin-bottom: .6rem; color: var(--ml-muted); }
        .ml-crumbs button { background: none; border: 0; cursor: pointer; color: var(--ml-accent); padding: 0; }
        .ml-folders { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .9rem; }
        .ml-folder { display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .8rem; border: 1px solid var(--ml-border); border-radius: .6rem; background: var(--ml-inset); font-size: .85rem; cursor: pointer; }
        .ml-folder.is-drop { outline: 2px dashed var(--ml-accent); }
        .ml-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .75rem; }
        .ml-card { position: relative; border: 1px solid var(--ml-border); border-radius: .7rem; overflow: hidden; background: var(--ml-surface); }
        .ml-card.is-sel { outline: 2px solid var(--ml-accent); }
        .ml-thumb { display: flex; align-items: center; justify-content: center; width: 100%; aspect-ratio: 1 / 1; background: var(--ml-inset); border: 0; cursor: pointer; padding: 0; }
        .ml-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .ml-thumb .ml-ico { width: 2.4rem; height: 2.4rem; color: var(--ml-muted); }
        .ml-cap { padding: .4rem .55rem .5rem; font-size: .78rem; }
        .ml-cap .nm { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ml-cap .mt { color: var(--ml-muted); font-size: .7rem; display: flex; gap: .4rem; align-items: center; }
        .ml-check { position: absolute; top: .4rem; left: .4rem; z-index: 2; background: var(--ml-surface); border-radius: .3rem; padding: .15rem; line-height: 0; border: 1px solid var(--ml-border); }
        .ml-badge { font-size: .62rem; font-weight: 700; padding: .05rem .35rem; border-radius: 999px; background: color-mix(in srgb, var(--ml-accent) 16%, transparent); color: var(--ml-accent); }
        .ml-list { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .ml-list th { text-align: left; font-size: .7rem; text-transform: uppercase; letter-spacing: .06em; color: var(--ml-muted); padding: .35rem .5rem; border-bottom: 1px solid var(--ml-border); }
        .ml-list td { padding: .4rem .5rem; border-bottom: 1px solid var(--ml-border); vertical-align: middle; }
        .ml-list tr.is-sel td { background: color-mix(in srgb, var(--ml-accent) 8%, transparent); }
        .ml-list .tn { width: 2.6rem; height: 2.6rem; object-fit: cover; border-radius: .4rem; background: var(--ml-inset); display: block; }
        .ml-sel { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .5rem .7rem; margin-bottom: .8rem; border-radius: .6rem; background: color-mix(in srgb, var(--ml-accent) 10%, transparent); font-size: .85rem; }
        .ml-empty { text-align: center; padding: 3rem 1rem; color: var(--ml-muted); font-size: .9rem; }
        .ml-drop { position: absolute; inset: 0; z-index: 20; display: flex; align-items: center; justify-content: center; border: 3px dashed var(--ml-accent); border-radius: .85rem; background: color-mix(in srgb, var(--ml-surface) 88%, transparent); font-weight: 700; color: var(--ml-accent); pointer-events: none; }
        .ml-pager { display: flex; gap: .5rem; align-items: center; justify-content: center; margin-top: 1rem; font-size: .85rem; color: var(--ml-muted); }
        .ml-detail { position: fixed; top: 0; right: 0; bottom: 0; width: min(26rem, 100vw); z-index: 40; overflow: auto; padding: 1rem; background: var(--ml-surface); border-left: 1px solid var(--ml-border); box-shadow: -8px 0 30px rgba(0,0,0,.18); }
        .ml-detail .pv { width: 100%; max-height: 16rem; object-fit: contain; background: var(--ml-inset); border-radius: .6rem; }
        .ml-field { display: block; margin-top: .65rem; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--ml-muted); }
        .ml-field input, .ml-field textarea, .ml-field select { display: block; width: 100%; margin-top: .25rem; font-weight: 400; text-transform: none; letter-spacing: 0; font-size: .85rem; background: var(--ml-inset); border: 1px solid var(--ml-border); border-radius: .5rem; padding: .4rem .6rem; color: var(--ml-text); }
        .ml-facts { margin-top: .9rem; font-size: .8rem; color: var(--ml-muted); display: grid; grid-template-columns: auto 1fr; gap: .2rem .8rem; }
        .ml-facts b { color: var(--ml-text); font-weight: 600; }
        .ml-uploads { position: fixed; left: 1rem; bottom: 1rem; width: min(22rem, calc(100vw - 2rem)); z-index: 50; max-height: 50vh; overflow: auto; }
        .ml-up { padding: .5rem .7rem; border-bottom: 1px solid var(--ml-border); font-size: .8rem; }
        .ml-up .bar { height: .3rem; background: var(--ml-inset); border-radius: 99px; overflow: hidden; margin-top: .3rem; }
        .ml-up .bar i { display: block; height: 100%; background: var(--ml-accent); transition: width .15s; }
        .ml-up.err .bar i { background: var(--ml-danger); }
        .ml-modal { position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,.45); }
        .ml-modal > div { width: min(24rem, 92vw); padding: 1.1rem; }
    </style>

    <script src="{{ asset('admin-media/media-upload.js') }}?v=1" data-navigate-once></script>
    <script>
        window.mediaLibrary = window.mediaLibrary || function (cfg) {
            return {
                uploads: [], seq: 0, running: false,
                dragOver: false, dropTarget: null,
                modal: { open: false, title: '', value: '', mode: '', id: null, parent: null },

                pick() { this.$refs.picker.click(); },
                onPick(e) { this.enqueue([...e.target.files], this.$wire.folderId); e.target.value = ''; },

                enqueue(files, folderId) {
                    files.forEach((file) => this.uploads.push({
                        id: ++this.seq, name: file.name, size: file.size, file, folderId,
                        pct: 0, state: 'queued', error: '',
                    }));
                    this.run();
                },

                async run() {
                    if (this.running) return;
                    this.running = true;
                    for (const u of this.uploads) {
                        if (u.state === 'queued') {
                            await this.send(u);
                            this.$wire.$refresh();
                        }
                    }
                    this.running = false;
                },

                async send(u) {
                    await OeMediaUploader.upload(u, cfg);
                    if (u.state === 'done') setTimeout(() => { this.uploads = this.uploads.filter((x) => x.id !== u.id); }, 4000);
                },

                dragFiles(e, id) {
                    const sel = [...this.$wire.selected];
                    e.dataTransfer.setData('application/x-media-ids', JSON.stringify(sel.includes(id) ? sel : [id]));
                    e.dataTransfer.effectAllowed = 'move';
                },
                dragFolder(e, id) {
                    e.dataTransfer.setData('application/x-media-folder', String(id));
                    e.dataTransfer.effectAllowed = 'move';
                },
                dropOn(e, folderId) {
                    this.dropTarget = null; this.dragOver = false;
                    const dt = e.dataTransfer;
                    const types = [...dt.types];
                    if (types.includes('application/x-media-ids')) {
                        this.$wire.moveFiles(JSON.parse(dt.getData('application/x-media-ids')), folderId);
                    } else if (types.includes('application/x-media-folder')) {
                        const id = parseInt(dt.getData('application/x-media-folder'), 10);
                        if (id && id !== folderId) this.$wire.moveFolder(id, folderId);
                    } else if (dt.files && dt.files.length) {
                        this.enqueue([...dt.files], folderId);
                    }
                },
                dropMain(e) {
                    const types = [...e.dataTransfer.types];
                    this.dragOver = false;
                    if (types.includes('Files')) this.enqueue([...e.dataTransfer.files], this.$wire.folderId);
                },

                openModal(mode, title, value, id, parent) { this.modal = { open: true, mode, title, value, id, parent }; this.$nextTick(() => this.$refs.modalInput && this.$refs.modalInput.focus()); },
                submitModal() {
                    const m = this.modal;
                    if (m.mode === 'create') this.$wire.createFolder(m.value, m.parent);
                    else if (m.mode === 'rename') this.$wire.renameFolder(m.id, m.value);
                    this.modal.open = false;
                },
                copy(text) { navigator.clipboard && navigator.clipboard.writeText(text); },
            };
        };
    </script>

    <div class="ml"
         x-data="mediaLibrary(@js($uploadConfig))"
         x-on:dragover.window.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) dragOver = true"
         x-on:dragleave.window="if (!$event.relatedTarget) dragOver = false"
         x-on:drop.window.prevent="dragOver = false">

        <div class="ml-shell">
            {{-- ─── Folder tree ─────────────────────────────────────── --}}
            <aside class="ml-panel ml-side">
                <div class="ml-side-head">
                    <span>Folders</span>
                    @if($canUpload)
                        <button type="button" class="ml-btn" style="padding:.15rem .45rem" title="New top-level folder"
                                x-on:click="openModal('create', 'New folder', '', null, null)">
                            <x-filament::icon icon="heroicon-o-plus" class="ml-ico" />
                        </button>
                    @endif
                </div>

                <button type="button" wire:click="openFolder(null)"
                        class="ml-tree {{ $current === null ? 'is-active' : '' }}">
                    <x-filament::icon icon="heroicon-o-squares-2x2" class="ml-ico" />
                    <span>All media</span><span class="n">{{ $allCount }}</span>
                </button>

                @foreach($tree as $node)
                    <button type="button" wire:key="tree-{{ $node['id'] }}"
                            wire:click="openFolder({{ $node['id'] }})"
                            class="ml-tree {{ $current?->id === $node['id'] ? 'is-active' : '' }}"
                            :class="{ 'is-drop': dropTarget === {{ $node['id'] }} }"
                            style="padding-left: {{ .5 + $node['depth'] * .9 }}rem"
                            @if($canUpload)
                                @unless($node['system']) draggable="true" x-on:dragstart="dragFolder($event, {{ $node['id'] }})" @endunless
                                x-on:dragover.prevent.stop="dropTarget = {{ $node['id'] }}"
                                x-on:dragleave="dropTarget = null"
                                x-on:drop.prevent.stop="dropOn($event, {{ $node['id'] }})"
                            @endif>
                        <x-filament::icon :icon="$current?->id === $node['id'] ? 'heroicon-s-folder-open' : 'heroicon-o-folder'" class="ml-ico" />
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $node['name'] }}</span>
                        <span class="n">{{ $node['count'] }}</span>
                    </button>
                @endforeach
            </aside>

            {{-- ─── Main area ───────────────────────────────────────── --}}
            <section class="ml-panel ml-main"
                     x-on:dragover.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) dragOver = true"
                     x-on:drop.prevent.stop="dropMain($event)">

                <div class="ml-drop" x-show="dragOver" x-cloak>Drop files to upload{{ $current ? ' into '.$current->name : '' }}</div>

                <div class="ml-bar">
                    <input type="search" class="ml-input" placeholder="Search name, title or alt text…" wire:model.live.debounce.400ms="search">
                    <select class="ml-select" wire:model.live="kind">
                        <option value="">All types</option>
                        <option value="image">Images</option>
                        <option value="document">Documents</option>
                        <option value="video">Videos</option>
                        <option value="archive">Archives</option>
                    </select>
                    <select class="ml-select" wire:model.live="sort">
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                        <option value="name">Name A–Z</option>
                        <option value="size">Largest first</option>
                    </select>
                    <button type="button" class="ml-btn" wire:click="$set('viewMode', '{{ $viewMode === 'grid' ? 'list' : 'grid' }}')"
                            title="Switch to {{ $viewMode === 'grid' ? 'list' : 'grid' }} view">
                        <x-filament::icon :icon="$viewMode === 'grid' ? 'heroicon-o-list-bullet' : 'heroicon-o-squares-2x2'" class="ml-ico" />
                    </button>
                    @if($canUpload)
                        <input type="file" multiple class="hidden" style="display:none" x-ref="picker" accept="{{ $accept }}" x-on:change="onPick($event)">
                        <button type="button" class="ml-btn primary" x-on:click="pick()">
                            <x-filament::icon icon="heroicon-o-arrow-up-tray" class="ml-ico" /> Upload
                        </button>
                    @endif
                </div>

                {{-- breadcrumb + folder actions --}}
                <div class="ml-crumbs">
                    <button type="button" wire:click="openFolder(null)">All media</button>
                    @foreach($breadcrumb as $crumb)
                        <span>/</span>
                        @if($loop->last)
                            <strong style="color:var(--ml-text)">{{ $crumb->name }}</strong>
                        @else
                            <button type="button" wire:click="openFolder({{ $crumb->id }})">{{ $crumb->name }}</button>
                        @endif
                    @endforeach

                    @if($current && $canUpload)
                        <span style="margin-left:auto;display:flex;gap:.4rem">
                            <button type="button" class="ml-btn" style="padding:.2rem .55rem" x-on:click="openModal('create', 'New subfolder in {{ addslashes($current->name) }}', '', null, {{ $current->id }})">New subfolder</button>
                            <button type="button" class="ml-btn" style="padding:.2rem .55rem" x-on:click="openModal('rename', 'Rename folder', @js($current->name), {{ $current->id }}, null)">Rename</button>
                            @if($canDelete && ! $current->isSystem())
                                <button type="button" class="ml-btn danger" style="padding:.2rem .55rem"
                                        x-on:click="if (confirm('Delete this folder? It must be empty.')) $wire.deleteFolder({{ $current->id }})">Delete</button>
                            @endif
                        </span>
                    @endif
                </div>

                @if($current && $subfolders->isNotEmpty())
                    <div class="ml-folders">
                        @foreach($subfolders as $sub)
                            <div class="ml-folder" wire:key="sub-{{ $sub->id }}" wire:click="openFolder({{ $sub->id }})"
                                 :class="{ 'is-drop': dropTarget === 's{{ $sub->id }}' }"
                                 @if($canUpload)
                                     draggable="true" x-on:dragstart="dragFolder($event, {{ $sub->id }})"
                                     x-on:dragover.prevent.stop="dropTarget = 's{{ $sub->id }}'"
                                     x-on:dragleave="dropTarget = null"
                                     x-on:drop.prevent.stop="dropOn($event, {{ $sub->id }})"
                                 @endif>
                                <x-filament::icon icon="heroicon-o-folder" class="ml-ico" /> {{ $sub->name }}
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- bulk bar --}}
                @if(count($selected) > 0)
                    <div class="ml-sel">
                        <strong>{{ count($selected) }} selected</strong>
                        @if($canUpload)
                            <select class="ml-select"
                                    x-on:change="if ($event.target.value) { $wire.moveFiles([...$wire.selected], parseInt($event.target.value, 10)); $event.target.value = '' }">
                                <option value="">Move to…</option>
                                @foreach($tree as $node)
                                    <option value="{{ $node['id'] }}">{{ str_repeat('— ', $node['depth']) }}{{ $node['name'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        @if($canDelete)
                            <button type="button" class="ml-btn danger"
                                    x-on:click="if (confirm('Delete the selected files? Files that are still in use are kept.')) $wire.deleteFiles([...$wire.selected])">Delete</button>
                        @endif
                        <button type="button" class="ml-btn" wire:click="clearSelection">Clear</button>
                    </div>
                @endif

                {{-- files --}}
                @if($files->isEmpty())
                    <div class="ml-empty">
                        <x-filament::icon icon="heroicon-o-photo" class="ml-ico" style="width:2.5rem;height:2.5rem;margin:0 auto .5rem" />
                        @if($search !== '' || $kind !== '')
                            No files match your search.
                        @else
                            {{ $current ? 'This folder is empty.' : 'No files yet.' }}
                            @if($canUpload) Drag files here or press Upload. @endif
                        @endif
                        <div style="margin-top:.4rem;font-size:.75rem">
                            Max size: images {{ $limits['image'] ?? '' }}, documents {{ $limits['document'] ?? '' }}, videos {{ $limits['video'] ?? '' }}.
                        </div>
                    </div>
                @elseif($viewMode === 'grid')
                    <div class="ml-grid">
                        @foreach($files as $file)
                            <div class="ml-card {{ in_array($file->id, $selected, true) ? 'is-sel' : '' }}" wire:key="file-{{ $file->id }}"
                                 @if($canUpload) draggable="true" x-on:dragstart="dragFiles($event, {{ $file->id }})" @endif>
                                <label class="ml-check">
                                    <input type="checkbox" wire:click="toggleSelect({{ $file->id }})" @checked(in_array($file->id, $selected, true))>
                                </label>
                                <button type="button" class="ml-thumb" wire:click="openDetail({{ $file->id }})" title="Details">
                                    @if($file->isImage())
                                        <img src="{{ $file->file_url }}" alt="{{ $file->alt_text }}" loading="lazy">
                                    @else
                                        <x-filament::icon :icon="$kindIcon($file->kind)" class="ml-ico" />
                                    @endif
                                </button>
                                <div class="ml-cap">
                                    <div class="nm" title="{{ $file->file_name }}">{{ $file->title ?: $file->file_name }}</div>
                                    <div class="mt">
                                        <span>{{ $human($file->size) }}</span>
                                        @if(in_array($file->id, $usedIds, true)) <span class="ml-badge">In use</span> @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <table class="ml-list">
                        <thead><tr><th style="width:2rem"></th><th style="width:3.4rem"></th><th>Name</th><th>Folder</th><th>Type</th><th>Size</th><th>Uploaded</th></tr></thead>
                        <tbody>
                        @foreach($files as $file)
                            <tr wire:key="row-{{ $file->id }}" class="{{ in_array($file->id, $selected, true) ? 'is-sel' : '' }}"
                                @if($canUpload) draggable="true" x-on:dragstart="dragFiles($event, {{ $file->id }})" @endif>
                                <td><input type="checkbox" wire:click="toggleSelect({{ $file->id }})" @checked(in_array($file->id, $selected, true))></td>
                                <td>
                                    @if($file->isImage())
                                        <img class="tn" src="{{ $file->file_url }}" alt="" loading="lazy">
                                    @else
                                        <x-filament::icon :icon="$kindIcon($file->kind)" class="ml-ico" style="width:1.8rem;height:1.8rem" />
                                    @endif
                                </td>
                                <td><button type="button" wire:click="openDetail({{ $file->id }})" style="text-align:left;background:none;border:0;cursor:pointer;color:var(--ml-accent);font-weight:600">{{ $file->title ?: $file->file_name }}</button>
                                    @if(in_array($file->id, $usedIds, true)) <span class="ml-badge">In use</span> @endif</td>
                                <td>{{ $file->folder?->name ?? '—' }}</td>
                                <td>{{ $file->kind ?? '—' }}</td>
                                <td>{{ $human($file->size) }}</td>
                                <td>{{ $file->created_at?->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif

                @if($lastPage > 1)
                    <div class="ml-pager">
                        <button type="button" class="ml-btn" wire:click="goToPage({{ $page - 1 }})" @disabled($page <= 1)>Previous</button>
                        <span>Page {{ $page }} of {{ $lastPage }} · {{ $total }} files</span>
                        <button type="button" class="ml-btn" wire:click="goToPage({{ $page + 1 }})" @disabled($page >= $lastPage)>Next</button>
                    </div>
                @endif
            </section>
        </div>

        {{-- ─── Detail drawer ───────────────────────────────────────── --}}
        @if($detailMedia)
            <aside class="ml-detail" wire:key="detail-{{ $detailMedia->id }}">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem">
                    <strong>File details</strong>
                    <button type="button" class="ml-btn" wire:click="closeDetail">Close</button>
                </div>

                @if($detailMedia->isImage())
                    <img class="pv" src="{{ $detailMedia->file_url }}" alt="{{ $detailMedia->alt_text }}">
                @elseif($detailMedia->kind === 'video')
                    <video class="pv" src="{{ $detailMedia->file_url }}" controls preload="metadata"></video>
                @else
                    <div class="pv" style="display:flex;align-items:center;justify-content:center;height:9rem">
                        <x-filament::icon :icon="$kindIcon($detailMedia->kind)" class="ml-ico" style="width:3rem;height:3rem" />
                    </div>
                @endif

                <label class="ml-field">File name <input type="text" wire:model="detail.file_name"></label>
                @error('detail.file_name') <div style="color:var(--ml-danger);font-size:.75rem">{{ $message }}</div> @enderror
                <label class="ml-field">Title <input type="text" wire:model="detail.title"></label>
                @if($detailMedia->isImage())
                    <label class="ml-field">Alt text <input type="text" wire:model="detail.alt_text" placeholder="Describe the image (SEO and accessibility)"></label>
                @endif
                <label class="ml-field">Caption <input type="text" wire:model="detail.caption"></label>

                <label class="ml-field">File URL
                    <span style="display:flex;gap:.4rem;margin-top:.25rem">
                        <input type="text" readonly value="{{ $detailMedia->file_url }}" style="margin-top:0" x-on:focus="$event.target.select()">
                        <button type="button" class="ml-btn" x-on:click="copy(@js($detailMedia->file_url))">Copy</button>
                    </span>
                </label>

                @if($canUpload)
                    <label class="ml-field">Folder
                        <select x-on:change="$wire.moveFiles([{{ $detailMedia->id }}], $event.target.value ? parseInt($event.target.value, 10) : null)">
                            @foreach($tree as $node)
                                <option value="{{ $node['id'] }}" @selected($detailMedia->folder_id === $node['id'])>{{ str_repeat('— ', $node['depth']) }}{{ $node['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <div class="ml-facts">
                    <span>Type</span><b>{{ $detailMedia->mime_type }}</b>
                    <span>Size</span><b>{{ $human($detailMedia->size) }}</b>
                    @if($detailMedia->width)<span>Dimensions</span><b>{{ $detailMedia->width }} × {{ $detailMedia->height }} px</b>@endif
                    <span>Uploaded</span><b>{{ $detailMedia->created_at?->format('M j, Y H:i') }}</b>
                    <span>Used in</span>
                    <b>
                        @forelse($detailUsage as $label => $count)
                            {{ $count }} × {{ $label }}@unless($loop->last), @endunless
                        @empty
                            Not used anywhere
                        @endforelse
                    </b>
                </div>

                <div style="display:flex;gap:.5rem;margin-top:1rem;flex-wrap:wrap">
                    @if($canUpload)<button type="button" class="ml-btn primary" wire:click="saveDetail">Save</button>@endif
                    <a class="ml-btn" href="{{ $detailMedia->file_url }}" target="_blank" rel="noopener">Open</a>
                    @if($canDelete)
                        <button type="button" class="ml-btn danger"
                                x-on:click="if (confirm('Delete this file permanently?')) $wire.deleteFiles([{{ $detailMedia->id }}])">Delete</button>
                    @endif
                </div>
            </aside>
        @endif

        {{-- ─── Upload progress ─────────────────────────────────────── --}}
        <div class="ml-panel ml-uploads" x-show="uploads.length" x-cloak>
            <template x-for="u in uploads" :key="u.id">
                <div class="ml-up" :class="{ err: u.state === 'error' }">
                    <div style="display:flex;justify-content:space-between;gap:.5rem">
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap" x-text="u.name"></span>
                        <span x-text="u.state === 'error' ? 'Failed' : (u.state === 'done' ? 'Done' : (u.state === 'queued' ? 'Waiting' : u.pct + '%'))"></span>
                    </div>
                    <div class="bar"><i :style="'width:' + u.pct + '%'"></i></div>
                    <div x-show="u.error" x-text="u.error" style="color:var(--ml-danger);margin-top:.2rem"></div>
                </div>
            </template>
            <div style="padding:.4rem .7rem;text-align:right">
                <button type="button" class="ml-btn" style="padding:.15rem .5rem" x-on:click="uploads = uploads.filter(u => u.state === 'uploading' || u.state === 'queued')">Clear finished</button>
            </div>
        </div>

        {{-- ─── Folder name dialog ──────────────────────────────────── --}}
        <div class="ml-modal" x-show="modal.open" x-cloak x-on:keydown.escape.window="modal.open = false" x-on:click.self="modal.open = false">
            <form class="ml-panel" x-on:submit.prevent="submitModal()">
                <strong x-text="modal.title"></strong>
                <label class="ml-field">Folder name
                    <input type="text" x-ref="modalInput" x-model="modal.value" maxlength="120" required>
                </label>
                <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
                    <button type="button" class="ml-btn" x-on:click="modal.open = false">Cancel</button>
                    <button type="submit" class="ml-btn primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</x-filament-panels::page>
