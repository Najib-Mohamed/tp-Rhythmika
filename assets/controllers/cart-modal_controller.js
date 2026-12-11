import { Controller } from '@hotwired/stimulus';

/*
 * Modale « drawer » du panier (élément <dialog> natif) :
 * - ouverture par les déclencheurs `data-action="cart-modal#open"` (liens vers /panier interceptés) ;
 * - fermeture par le bouton ✕, Échap (natif), clic sur le fond, ou changement de page Turbo ;
 * - le focus revient au déclencheur, le défilement de la page est bloqué pendant l'ouverture.
 * Sans JavaScript, les déclencheurs restent de simples liens vers /panier.
 */
export default class extends Controller {
    static targets = ['dialog'];

    open(event) {
        event.preventDefault();
        this.trigger = event.currentTarget;
        this.dialogTarget.showModal();
        document.documentElement.classList.add('overflow-hidden');
        this.#setExpanded(true);
    }

    close() {
        if (this.dialogTarget.open) {
            this.dialogTarget.close(); // déclenche l'évènement `close`, géré par onClose()
        }
    }

    // Clic sur le fond (::backdrop) : la cible est le <dialog> lui-même.
    closeOnBackdrop(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }

    // Appelé à chaque fermeture, y compris par la touche Échap.
    onClose() {
        document.documentElement.classList.remove('overflow-hidden');
        this.#setExpanded(false);
        const trigger = this.trigger?.isConnected ? this.trigger : null;
        trigger?.focus();
    }

    disconnect() {
        document.documentElement.classList.remove('overflow-hidden');
    }

    #setExpanded(value) {
        this.element
            .querySelectorAll('[data-cart-modal-trigger]')
            .forEach((el) => el.setAttribute('aria-expanded', value ? 'true' : 'false'));
    }
}
