import { Controller } from '@hotwired/stimulus';

/*
 * Toast du panier : écoute l'événement navigateur `cart:notify` ({ message, type }) émis par le
 * composant Live AddToCartButtonComponent et affiche une notification qui disparaît seule.
 * Aucune requête réseau : le serveur est déjà sollicité par le Live Component.
 */
export default class extends Controller {
    static targets = ['template'];
    static values = { delay: { type: Number, default: 4000 } };

    static styles = {
        success: ['bg-success-container', 'text-on-success-container', 'border-success'],
        warning: ['bg-warning-container', 'text-on-warning-container', 'border-warning'],
        error: ['bg-light-error-container', 'text-light-on-error-container', 'border-light-error'],
    };

    static icons = { success: 'check_circle', warning: 'warning', error: 'error' };

    show(event) {
        const { message = '', type = 'success' } = event.detail ?? {};
        const toast = this.templateTarget.content.firstElementChild.cloneNode(true);
        const kind = type in this.constructor.styles ? type : 'success';

        toast.classList.add(...this.constructor.styles[kind]);
        toast.querySelector('[data-role="icon"]').textContent = this.constructor.icons[kind];
        toast.querySelector('[data-role="message"]').textContent = message;
        this.element.append(toast);

        setTimeout(() => toast.remove(), this.delayValue);
    }
}
