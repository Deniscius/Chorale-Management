// Computers show every section; CSS hides all but the current one on phones only.
const isPhone = () => window.matchMedia('(max-width:639px)').matches;

export function formSteps(editing = false) {
    return {
        editing, step: 0, titles: [], submitted: false,
        // Declared here: Alpine would otherwise write them on the enclosing modal.
        root: null, removeHook: null,
        get last() { return this.step >= this.titles.length - 1; },
        sections() { return [...this.root.querySelectorAll('[data-form-step]')]; },
        isCurrent(section) { return this.titles.indexOf(section.dataset.formStep) === this.step; },
        init() {
            this.root = this.$el;
            this.titles = this.sections().map(section => section.dataset.formStep);
            this.removeHook = window.Livewire?.hook('commit', ({ component, succeed }) => {
                if (!component.el.contains(this.root)) return;
                succeed(() => {
                    if (!this.submitted) return;
                    this.submitted = false;
                    // The server has the last word: open the step holding the first mistake.
                    setTimeout(() => {
                        const field = this.root.isConnected && this.root.querySelector('[aria-invalid="true"]');
                        if (field) this.reveal(field);
                    });
                });
            });
        },
        destroy() { this.removeHook?.(); },
        go(step) {
            this.step = Math.max(0, Math.min(step, this.titles.length - 1));
            this.$nextTick(() => {
                const title = this.sections()[this.step]?.querySelector('.form-step-title');
                title?.focus({ preventScroll: true });
                this.root.scrollIntoView({ block: 'start' });
            });
        },
        next() {
            const fields = this.sections()[this.step].querySelectorAll('input, select, textarea');
            for (const field of fields) if (!field.reportValidity()) return;
            this.go(this.step + 1);
        },
        // Enter in an early step means "continue", not "save".
        enter(event) {
            const field = event.target;
            if (!isPhone() || this.last || event.defaultPrevented || field.tagName !== 'INPUT' || field.getAttribute('role') === 'combobox') return;
            event.preventDefault();
            this.next();
        },
        reveal(field) {
            const step = this.titles.indexOf(field.closest('[data-form-step]')?.dataset.formStep);
            if (step < 0 || step === this.step || !isPhone()) return;
            this.step = step;
            this.$nextTick(() => {
                field.focus();
                field.scrollIntoView({ block: 'center' });
            });
        },
    };
}
