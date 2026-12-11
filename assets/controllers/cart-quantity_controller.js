import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/*
 * Quantités du panier avec mise à jour optimiste (le serveur peut être lent) :
 * - un clic sur + / − met tout de suite à jour le chiffre, le total de ligne et le sous-total ;
 * - UNE seule action Live `setQuantity` par ligne est envoyée, 400 ms après le dernier clic ;
 * - le rendu serveur qui revient fait foi. S'il arrive pendant que l'utilisateur clique encore
 *   (modifications en attente), on réapplique ces modifications pour ne perdre aucun clic.
 * Les montants sont des centimes entiers (data-attributs), formatés comme App\Service\PriceFormatter.
 */
export default class extends Controller {
    static targets = ['row', 'subtotal', 'count'];
    static values = { delay: { type: Number, default: 400 } };

    pending = new Map(); // id produit => quantité souhaitée
    timer = null;

    connect() {
        this.liveElement = this.element.closest('[data-controller~="live"]');
        this.onRender = () => this.#reapplyPending();
        this.liveElement?.addEventListener('live:render', this.onRender);
    }

    disconnect() {
        this.liveElement?.removeEventListener('live:render', this.onRender);
        clearTimeout(this.timer);
        if (this.pending.size > 0) {
            this.#flush(); // navigation rapide : on n'abandonne pas les clics en attente
        }
    }

    decrement(event) {
        this.#change(event, -1);
    }

    increment(event) {
        this.#change(event, 1);
    }

    #change(event, delta) {
        const row = event.currentTarget.closest('[data-cart-quantity-target="row"]');
        const current = this.pending.get(row.dataset.id) ?? parseInt(row.dataset.quantity, 10);
        const next = Math.max(1, Math.min(current + delta, parseInt(row.dataset.max, 10)));
        if (next === current) {
            return;
        }
        this.pending.set(row.dataset.id, next);
        this.#paint(row, next);
        this.#paintTotals();

        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.#flush(), this.delayValue);
    }

    #flush() {
        const entries = [...this.pending.entries()];
        this.pending.clear();
        if (entries.length === 0 || !this.liveElement) {
            return;
        }
        getComponent(this.liveElement).then((component) => {
            entries.forEach(([id, quantity]) => component.action('setQuantity', { id, quantity }));
        });
    }

    #reapplyPending() {
        if (this.pending.size === 0) {
            return;
        }
        this.rowTargets.forEach((row) => {
            if (this.pending.has(row.dataset.id)) {
                this.#paint(row, this.pending.get(row.dataset.id));
            }
        });
        this.#paintTotals();
    }

    #paint(row, quantity) {
        const unit = parseInt(row.dataset.unitPrice, 10);
        row.dataset.quantity = String(quantity);
        row.querySelector('[data-role="quantity"]').textContent = String(quantity);
        row.querySelector('[data-role="line-total"]').textContent = this.#format(unit * quantity);
        row.querySelector('[data-role="decrement"]').disabled = quantity <= 1;
        row.querySelector('[data-role="increment"]').disabled = quantity >= parseInt(row.dataset.max, 10);
    }

    #paintTotals() {
        let subtotal = 0;
        let count = 0;
        this.rowTargets.forEach((row) => {
            const quantity = parseInt(row.dataset.quantity, 10);
            subtotal += parseInt(row.dataset.unitPrice, 10) * quantity;
            count += quantity;
        });
        if (this.hasSubtotalTarget) {
            this.subtotalTarget.textContent = this.#format(subtotal);
        }
        if (this.hasCountTarget) {
            this.countTarget.textContent = String(count);
        }
    }

    // Identique à App\Service\PriceFormatter : « 1 299,00 € » (espace fine insécable, puis insécable avant €).
    #format(cents) {
        const euros = Math.floor(cents / 100);
        const rest = String(cents % 100).padStart(2, '0');
        const integer = String(euros).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        return `${integer},${rest} €`;
    }
}
