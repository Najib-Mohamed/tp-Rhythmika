/*
 * Script du back-office EasyAdmin (entrée « admin » de l'importmap, chargée avec un nonce CSP).
 * Confirmation avant envoi d'un formulaire portant data-confirm (remplace l'ancien onsubmit inline,
 * interdit par la Content Security Policy). Délégation d'événement : fonctionne aussi après Turbo/AJAX.
 */
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const message = form.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Affiche le nom du fichier choisi dans le champ d'image Vich (l'attribut onchange inline d'EasyAdmin est bloqué par la CSP).
document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || 'file' !== input.type || !input.id.endsWith('_file') || !input.files?.length) {
        return;
    }

    const label = document.getElementById(`${input.id}_new_file_name`);
    if (label) {
        label.textContent = input.files[0].name;
    }
});
