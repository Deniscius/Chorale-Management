// Une seule fenêtre de confirmation par page : le bouton d'origine reçoit la réponse
// et lance lui-même son action, dans son propre composant Livewire.
export const confirmDialog = () => ({
    request: null,
    trigger: null,

    show(event) {
        this.trigger = event.target;
        this.request = event.detail;
    },

    close() {
        this.request = null;
        this.trigger = null;
    },

    accept() {
        const trigger = this.trigger;
        this.close();
        if (trigger?.isConnected) trigger.dispatchEvent(new CustomEvent('confirm-accepted'));
    },
});
