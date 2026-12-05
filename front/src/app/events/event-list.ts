import { DatePipe, DOCUMENT } from '@angular/common';
import { Component, computed, inject, input, signal } from '@angular/core';
import { forkJoin } from 'rxjs';
import { apiErrorMessage, EventItem, EventService, Registration } from './event.service';

/** « 15,00 € » (séparateur insécable fourni par Intl) */
const EUROS = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

@Component({
  selector: 'app-event-list',
  imports: [DatePipe],
  template: `
    <h1>Événements à venir</h1>

    <!-- Ticket 2 : simple message au retour de Stripe. Rien n'est validé ici : seul le webhook passe l'inscription à « payée ». -->
    @if (payment() === 'success') {
      <p class="banner banner-ok" role="status">
        Merci ! Votre paiement est en cours de confirmation par Stripe : votre inscription
        apparaîtra comme payée d'ici quelques instants.
      </p>
    } @else if (payment() === 'cancel') {
      <p class="banner" role="status">
        Paiement annulé. Votre place reste réservée quelques minutes : vous pouvez payer ou annuler
        votre inscription.
      </p>
    }

    @if (loadError()) {
      <p class="error" role="alert">{{ loadError() }}</p>
    } @else if (events() === null) {
      <p>Chargement…</p>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          @let registration = registrationsByEvent().get(event['@id']);
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</p>
            <p class="price">{{ price(event) }}</p>

            <p class="places">
              @if (registration?.status === 'pending_payment') {
                <span class="badge badge-pending">Paiement en attente</span>
              } @else if (registration?.status === 'paid') {
                <span class="badge badge-ok">Payé</span>
              } @else if (registration) {
                <span class="badge badge-ok">Inscrit</span>
              } @else if (event.remainingPlaces === 0) {
                <span class="badge badge-full">Complet</span>
              }
              <span class="muted">
                {{ event.remainingPlaces }} place{{
                  event.remainingPlaces > 1 ? 's' : ''
                }}
                restante{{ event.remainingPlaces > 1 ? 's' : '' }} sur {{ event.capacity }}
              </span>
            </p>

            @if (registration) {
              @if (registration.status === 'pending_payment' && registration.checkoutUrl) {
                <button
                  type="button"
                  class="primary"
                  [disabled]="busy() === event.id"
                  (click)="pay(registration)"
                >
                  Payer
                </button>
              }
              <button
                type="button"
                [disabled]="busy() === event.id"
                (click)="cancel(event, registration)"
              >
                Annuler
              </button>
            } @else {
              <button
                type="button"
                class="primary"
                [disabled]="busy() === event.id || event.remainingPlaces === 0"
                (click)="register(event)"
              >
                S'inscrire
              </button>
            }

            @if (errors()[event.id]; as message) {
              <p class="error" role="alert">{{ message }}</p>
            }
          </li>
        } @empty {
          <li>Aucun événement pour le moment.</li>
        }
      </ul>
    }
  `,
})
export class EventList {
  private readonly service = inject(EventService);
  private readonly document = inject(DOCUMENT);

  /** Ticket 2 : ?payment=success|cancel, ajouté par Stripe au retour (liaison des query params par le routeur). */
  readonly payment = input<string>();

  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly registrations = signal<Registration[]>([]);
  protected readonly loadError = signal<string | null>(null);
  /** Message d'erreur par événement (complet, déjà inscrit...) */
  protected readonly errors = signal<Record<number, string>>({});
  /** Id de l'événement dont une action est en cours (bouton désactivé) */
  protected readonly busy = signal<number | null>(null);

  /** IRI de l'événement -> mon inscription */
  protected readonly registrationsByEvent = computed(
    () => new Map(this.registrations().map((r) => [r.event, r])),
  );

  constructor() {
    this.load();
  }

  /** « Gratuit » ou « 15,00 € » */
  protected price(event: EventItem): string {
    if (!event.priceCents) {
      return 'Gratuit';
    }
    return EUROS.format(event.priceCents / 100);
  }

  protected register(event: EventItem): void {
    this.startAction(event);
    this.service.register(event).subscribe({
      next: (registration) => {
        // Événement payant : direction la page Stripe Checkout.
        if (registration.status === 'pending_payment' && registration.checkoutUrl) {
          this.pay(registration);
        } else {
          this.load();
        }
      },
      error: (error: unknown) => this.fail(event, error),
    });
  }

  protected pay(registration: Registration): void {
    if (registration.checkoutUrl) {
      this.document.location.assign(registration.checkoutUrl);
    }
  }

  protected cancel(event: EventItem, registration: Registration): void {
    this.startAction(event);
    this.service.cancel(registration).subscribe({
      next: () => this.load(),
      error: (error: unknown) => this.fail(event, error),
    });
  }

  /** Recharge événements + inscriptions sans recharger la page : places restantes toujours à jour. */
  private load(): void {
    forkJoin({
      events: this.service.list(),
      registrations: this.service.myRegistrations(),
    }).subscribe({
      next: ({ events, registrations }) => {
        this.events.set(events);
        this.registrations.set(registrations);
        this.busy.set(null);
      },
      error: () => {
        this.loadError.set("Impossible de charger les événements. L'API est-elle démarrée ?");
        this.busy.set(null);
      },
    });
  }

  private startAction(event: EventItem): void {
    this.busy.set(event.id);
    this.errors.update((errors) => {
      const others = { ...errors };
      delete others[event.id];
      return others;
    });
  }

  private fail(event: EventItem, error: unknown): void {
    this.errors.update((errors) => ({ ...errors, [event.id]: apiErrorMessage(error) }));
    // Les places ont peut-être changé (ex. « Complet ») : on rafraîchit l'affichage.
    this.load();
  }
}
