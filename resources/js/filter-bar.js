// The server decides the results; this only folds secondary filters on phones.
export function filterBar() {
    return {
        open: false, total: 0, active: 0,
        init() {
            this.count();
            this.$nextTick(() => this.count());
        },
        count() {
            const selects = [...this.$refs.fields.querySelectorAll('select')];
            this.total = selects.length;
            this.active = selects.filter(select => select.value !== '').length;
        },
    };
}
