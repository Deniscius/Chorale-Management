// The native select remains the source of truth for forms, Livewire and no-JS use.
export const normalizeChoice = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('fr').trim();

export function choiceField() {
    return {
        enhanced: false, open: false, query: '', value: '', options: [], active: -1,
        validationMessage: '', label: '', placeholder: 'Rechercher ou choisir…', disabled: false, description: '', invalid: false,
        init() {
            this.refresh();
            this.onViewport = () => this.position();
            window.visualViewport?.addEventListener('resize', this.onViewport);
            window.visualViewport?.addEventListener('scroll', this.onViewport);
            this.observer = new MutationObserver(() => this.refresh());
            this.observer.observe(this.$refs.native, { childList: true, subtree: true, attributes: true });
            this.onReset = () => setTimeout(() => this.refresh(), 0);
            this.$refs.native.form?.addEventListener('reset', this.onReset);
        },
        destroy() {
            this.observer?.disconnect();
            window.visualViewport?.removeEventListener('resize', this.onViewport);
            window.visualViewport?.removeEventListener('scroll', this.onViewport);
            this.$refs.native?.form?.removeEventListener('reset', this.onReset);
        },
        refresh() {
            const native = this.$refs.native;
            // Le formulaire vient d'être refermé : il n'y a plus de liste à relire.
            if (!native) return;
            this.options = [...native.options].map(option => ({
                value: option.value, text: option.textContent.replace(/\s+/g, ' ').trim(),
                group: option.parentElement.tagName === 'OPTGROUP' ? option.parentElement.label : '',
                disabled: option.disabled || (option.parentElement.tagName === 'OPTGROUP' && option.parentElement.disabled),
            }));
            this.enhanced = !native.multiple && native.size <= 1 && (this.options.length > 8 || native.hasAttribute('data-searchable'));
            this.disabled = native.disabled || native.matches(':disabled');
            this.label = native.getAttribute('aria-label') || [...native.labels].map(label => label.textContent.trim()).join(' ') || native.name || 'Choisir une option';
            this.description = native.getAttribute('aria-describedby') || '';
            this.invalid = native.getAttribute('aria-invalid') === 'true';
            this.placeholder = native.getAttribute('data-placeholder') || this.emptyText || 'Rechercher ou choisir…';
            this.value = native.value;
            if (native.validity.valid) this.validationMessage = '';
            if (!this.open) this.query = this.selectedText;
            if (this.disabled || !this.enhanced) this.close();
        },
        // « Tous les types » tells more than a generic prompt; a bare dash does not.
        get emptyText() { return this.options.find(option => option.value === '' && /\p{L}/u.test(option.text))?.text || ''; },
        get selectedText() { return this.options.find(option => option.value === this.value && option.value !== '')?.text || ''; },
        get matches() {
            if (!this.enhanced || !this.open) return [];
            const words = normalizeChoice(this.query).split(/\s+/).filter(Boolean);
            return this.options.filter(option => words.every(word => normalizeChoice(`${option.text} ${option.group}`).includes(word)));
        },
        get visibleOptions() { return this.matches.slice(0, 100); },
        show() {
            if (this.disabled || this.open) return;
            this.open = true; this.query = ''; this.active = -1;
            this.$nextTick(() => {
                const popup = this.$refs.popup;
                if (popup.showPopover) popup.showPopover();
                this.position();
            });
        },
        position() {
            if (!this.open) return;
            const box = this.$refs.input.getBoundingClientRect();
            const viewportTop = window.visualViewport?.offsetTop || 0;
            const viewportBottom = viewportTop + (window.visualViewport?.height || innerHeight);
            const availableBelow = viewportBottom - box.bottom - 12;
            const above = availableBelow < 220 && box.top > availableBelow;
            const height = Math.max(80, Math.min(360, above ? box.top - viewportTop - 12 : availableBelow));
            Object.assign(this.$refs.popup.style, {
                width: `${Math.min(box.width, innerWidth - 24)}px`,
                left: `${Math.max(12, Math.min(box.left, innerWidth - box.width - 12))}px`,
                top: above ? 'auto' : `${box.bottom + 4}px`,
                bottom: above ? `${innerHeight - box.top + 4}px` : 'auto',
                maxHeight: `${height}px`,
            });
        },
        close() {
            if (this.$refs.popup?.hidePopover && this.$refs.popup.matches(':popover-open')) this.$refs.popup.hidePopover();
            this.open = false; this.active = -1; this.query = this.selectedText;
        },
        choose(option) {
            if (!option || option.disabled) return;
            const native = this.$refs.native;
            native.value = option.value;
            this.value = option.value;
            this.close();
            native.dispatchEvent(new Event('input', { bubbles: true }));
            native.dispatchEvent(new Event('change', { bubbles: true }));
            this.$refs.input.focus();
        },
        move(direction) {
            if (!this.open) this.show();
            const options = this.visibleOptions;
            let next = this.active < 0 && direction < 0 ? 0 : this.active;
            for (let count = 0; count < options.length; count++) {
                next = (next + direction + options.length) % options.length;
                if (!options[next].disabled) { this.active = next; break; }
            }
            this.$nextTick(() => this.$refs.popup.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
        },
    };
}
