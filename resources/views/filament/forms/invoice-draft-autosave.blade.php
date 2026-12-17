{{-- Keeps a copy of the unsaved invoice form in THIS browser (localStorage, one slot per admin, kept 14 days) and
     offers to restore it after an accidental refresh, closed tab or crash. Nothing is sent to the server.
     Inline styles on purpose: the admin theme only compiles the Tailwind classes it already uses. --}}
<div
    wire:ignore
    x-data="{
        key: '{{ $key }}',
        draft: null,
        timer: null,
        savedAt: '',
        read() { try { return JSON.parse(localStorage.getItem(this.key)) } catch (e) { return null } },
        drop() { try { localStorage.removeItem(this.key) } catch (e) {} },
        has(d) {
            return !! d && (String(d.client_name || '').trim() !== '' || String(d.client_company || '').trim() !== ''
                || Object.values(d.items || {}).some(i => String(i.description || '').trim() !== '' || String(i.unit_price ?? '').trim() !== ''));
        },
        init() {
            const saved = this.read();
            if (saved && saved.data && this.has(saved.data) && Date.now() - saved.at < 14 * 864e5) { this.draft = saved } else if (saved) { this.drop() }
            $wire.$watch('data', () => { clearTimeout(this.timer); this.timer = setTimeout(() => this.save(), 1200) });
        },
        save() {
            if (this.draft) { return }
            const data = JSON.parse(JSON.stringify($wire.data));
            delete data.paste_message;
            if (! this.has(data)) { return }
            try { localStorage.setItem(this.key, JSON.stringify({ at: Date.now(), data })); this.savedAt = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) } catch (e) {}
        },
        restore() { $wire.restoreDraft(this.draft.data); this.draft = null },
        discard() { this.drop(); this.draft = null },
    }"
>
    <div
        x-show="draft"
        x-cloak
        style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .75rem 1rem; border: 1px solid #f59e0b; border-radius: .75rem; background: rgba(245, 158, 11, .12);"
    >
        <span style="flex: 1 1 14rem;">
            You have an unsaved draft from <strong x-text="draft ? new Date(draft.at).toLocaleString() : ''"></strong>.
        </span>
        <button type="button" x-on:click="restore()" style="font-weight: 600; padding: .4rem .9rem; border-radius: .5rem; background: #f59e0b; color: #0a1228;">Restore it</button>
        <button type="button" x-on:click="discard()" style="padding: .4rem .9rem; border-radius: .5rem; border: 1px solid rgba(128, 128, 128, .5);">Discard</button>
    </div>
    <p x-show="savedAt && ! draft" x-cloak style="font-size: .8rem; opacity: .7; margin: 0;">
        Draft kept in this browser at <span x-text="savedAt"></span>. It is removed when you press Create.
    </p>
</div>
