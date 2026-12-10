import { Controller } from '@hotwired/stimulus';

/*
 * Formulaire de filtres en GET : soumis dès qu'un champ change (aucun fetch, simple requestSubmit).
 * Le bouton « Filtrer » (cible `fallback`) sert de repli : il n'est masqué que lorsque ce contrôleur est actif.
 */
export default class extends Controller {
    static targets = ['fallback'];

    connect() {
        this.fallbackTargets.forEach((element) => element.classList.add('hidden'));
    }

    submit() {
        this.element.requestSubmit();
    }
}
