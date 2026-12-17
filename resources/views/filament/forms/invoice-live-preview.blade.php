{{-- The invoice as HTML inside a sandboxed frame, scaled to the width of its column (A4 = 794px wide).
     Plain inline styles on purpose: the admin theme only compiles the Tailwind classes it already uses. --}}
<div
    x-data="{ s: 0.5, fit() { if (! this.$refs.box) { return } this.s = Math.max(0.2, this.$refs.box.clientWidth / 794) } }"
    x-init="fit(); new ResizeObserver(() => fit()).observe($refs.box)"
>
    <div
        x-ref="box"
        style="width: 100%; overflow: hidden; background: #fff; border: 1px solid rgba(128, 128, 128, .35); border-radius: .5rem;"
        :style="{ height: (1123 * s) + 'px' }"
    >
        <iframe
            srcdoc="{{ $html }}"
            title="Invoice preview"
            sandbox=""
            style="width: 794px; height: 1123px; border: 0; background: #fff; transform-origin: 0 0; display: block;"
            :style="{ transform: 'scale(' + s + ')' }"
        ></iframe>
    </div>
</div>
