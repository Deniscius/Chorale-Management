const defaults = {
    403: 'Votre rôle ne permet pas cette action.',
    404: 'Cet élément n’existe plus. Rechargez la page.',
    413: 'Le fichier est trop volumineux.',
    419: 'Votre session a expiré. Rechargez la page avant de recommencer.',
    429: 'Trop de demandes en peu de temps. Patientez un instant avant de réessayer.',
};

/** A refused action keeps the person on the page: say why in a toast instead of covering the screen. */
export function actionError(status, content, parse = html => new DOMParser().parseFromString(html, 'text/html')) {
    if (status === 0 || status >= 500) {
        return { type: 'error', message: 'L’action n’a pas pu aboutir. Vérifiez votre connexion puis réessayez.' };
    }
    if (status < 400) return null;
    // Only these two carry an explanation written for the action itself.
    const detail = [409, 422].includes(status) && content
        ? parse(content).querySelector('[data-error-message]')?.textContent.trim() : '';
    return {
        type: status === 419 ? 'warning' : 'error',
        message: detail || defaults[status] || 'Cette action n’est pas possible pour le moment. Rechargez la page puis réessayez.',
    };
}
