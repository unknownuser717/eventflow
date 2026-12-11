import { DatePipe, DOCUMENT } from '@angular/common';
import { Component, computed, inject, input, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { forkJoin } from 'rxjs';
import { ToastService } from '../core/toast.service';
import { apiErrorMessage, EventItem, EventService, Registration } from './event.service';

/** « 15,00 € » (séparateur insécable fourni par Intl) */
const EUROS = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

@Component({
  selector: 'app-event-list',
  imports: [DatePipe],
  template: `
    <!-- Ticket 2 : simple message au retour de Stripe. Rien n'est validé ici : seul le webhook passe l'inscription à « payée ». -->
    @if ((payment() === 'success' || payment() === 'cancel') && !paymentBannerClosed()) {
      <div
        class="payment-banner alert"
        [class.alert-success]="payment() === 'success'"
        [class.alert-warning]="payment() === 'cancel'"
        role="status"
      >
        <svg class="alert-icon" viewBox="0 0 24 24" aria-hidden="true">
          @if (payment() === 'success') {
            <path d="m5 12.5 4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.5" />
          } @else {
            <path d="M12 7v6m0 3.5v.5" stroke="currentColor" stroke-width="2.6" />
          }
        </svg>
        <div>
          @if (payment() === 'success') {
            <p class="alert-title">Paiement reçu, merci !</p>
            <p>
              Stripe confirme votre paiement : votre inscription apparaîtra comme payée d'ici
              quelques instants.
            </p>
          } @else {
            <p class="alert-title">Paiement annulé</p>
            <p>
              Votre place reste réservée quelques minutes : vous pouvez payer ou annuler votre
              inscription.
            </p>
          }
        </div>
        <button
          type="button"
          class="btn btn-ghost btn-sm"
          aria-label="Fermer le message de paiement"
          (click)="paymentBannerClosed.set(true)"
        >
          Fermer
        </button>
      </div>
    }

    <header class="page-header">
      <div>
        <p class="page-kicker">Billetterie</p>
        <h1>Événements à venir</h1>
        <p class="page-subtitle">
          Réservez votre place en un clic. Les billets arrivent par mail et restent téléchargeables
          ici.
        </p>
      </div>
      @if (events(); as list) {
        <p class="page-count" aria-live="polite">
          <strong>{{ list.length }}</strong> événement{{ list.length > 1 ? 's' : '' }}
          @if (registrations().length) {
            · <strong>{{ registrations().length }}</strong> inscription{{
              registrations().length > 1 ? 's' : ''
            }}
          }
        </p>
      }
    </header>

    @if (loadError()) {
      <div class="state state-error">
        <svg class="state-icon" viewBox="0 0 64 64" aria-hidden="true">
          <path
            d="M8 20a4 4 0 0 1 4-4h40a4 4 0 0 1 4 4v6a6 6 0 0 0 0 12v6a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4v-6a6 6 0 0 0 0-12z"
            fill="var(--color-danger-bg)"
            stroke="currentColor"
            stroke-width="2.5"
          />
          <path d="m26 26 12 12m0-12L26 38" stroke="currentColor" stroke-width="3" />
        </svg>
        <h2>Oups, la billetterie ne répond pas</h2>
        <p class="error" role="alert">{{ loadError() }}</p>
        <button type="button" class="btn btn-secondary" (click)="reload()">Réessayer</button>
      </div>
    } @else if (events() === null) {
      <div role="status">
        <span class="visually-hidden">Chargement des événements…</span>
        <ul class="cards" aria-hidden="true">
          @for (placeholder of [1, 2, 3]; track placeholder) {
            <li class="ticket ticket-skeleton">
              <div class="ticket-stub">
                <span class="skeleton skeleton-day"></span>
                <span class="skeleton skeleton-pill skeleton-price"></span>
              </div>
              <div class="ticket-body">
                <span class="skeleton skeleton-title"></span>
                <span class="skeleton skeleton-text"></span>
                <span class="skeleton skeleton-text skeleton-short"></span>
                <span class="skeleton skeleton-gauge"></span>
                <span class="skeleton skeleton-pill skeleton-button"></span>
              </div>
            </li>
          }
        </ul>
      </div>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          @let registration = registrationsByEvent().get(event['@id']);
          <li
            class="card ticket"
            [style.--i]="$index"
            [class.is-registered]="registration"
            [class.is-full]="!registration && event.remainingPlaces === 0"
          >
            <!-- Talon : date en gros et prix -->
            <div class="ticket-stub">
              <time class="ticket-date" [attr.datetime]="event.startsAt">
                <span class="ticket-weekday">{{ event.startsAt | date: 'EEE' }}</span>
                <span class="ticket-day">{{ event.startsAt | date: 'd' }}</span>
                <span class="ticket-month">{{ event.startsAt | date: 'MMM' }}</span>
                <span class="ticket-time">{{ event.startsAt | date: 'HH:mm' }}</span>
              </time>
              <p
                class="price badge"
                [class.badge-free]="!event.priceCents"
                [class.badge-paid]="event.priceCents"
              >
                {{ price(event) }}
              </p>
            </div>

            <div class="ticket-body">
              <h2 class="ticket-title">{{ event.title }}</h2>
              <p class="ticket-meta">
                <svg viewBox="0 0 20 20" aria-hidden="true">
                  <path
                    d="M10 18s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10Zm0-7.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"
                    fill="currentColor"
                    fill-rule="evenodd"
                  />
                </svg>
                <span
                  >{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</span
                >
              </p>
              @if (event.description) {
                <p class="ticket-description">{{ event.description }}</p>
              }

              @if (registration || event.remainingPlaces === 0) {
                <p class="places">
                  @if (registration?.status === 'pending_payment') {
                    <span class="badge badge-pending">Paiement en attente</span>
                  } @else if (registration?.status === 'paid') {
                    <span class="badge badge-registered">Payé</span>
                  } @else if (registration) {
                    <span class="badge badge-registered">Inscrit</span>
                  } @else {
                    <span class="badge badge-full">Complet</span>
                  }
                </p>
              }

              <!-- Jauge : vert, orange puis rouge selon le remplissage (le texte reste la vraie information) -->
              <div class="gauge" [attr.data-level]="fillLevel(event)">
                <p class="gauge-label">
                  <span>
                    {{ event.remainingPlaces }} place{{
                      event.remainingPlaces > 1 ? 's' : ''
                    }}
                    restante{{ event.remainingPlaces > 1 ? 's' : '' }} sur {{ event.capacity }}
                  </span>
                  <span class="gauge-percent" aria-hidden="true">{{ fillPercent(event) }} %</span>
                </p>
                <div class="gauge-track" aria-hidden="true">
                  <span class="gauge-fill" [style.width.%]="fillPercent(event)"></span>
                </div>
              </div>

              <div class="ticket-actions">
                @if (registration) {
                  <!-- Ticket 3 : billet généré par le worker, quelques secondes après la confirmation -->
                  @if (registration.ticketAvailable) {
                    <button
                      type="button"
                      class="btn btn-ink"
                      [disabled]="busy() === event.id"
                      [attr.aria-label]="'Télécharger mon billet pour ' + event.title"
                      (click)="downloadTicket(event, registration)"
                    >
                      <svg viewBox="0 0 20 20" aria-hidden="true">
                        <path
                          d="M10 3v9m0 0-3.5-3.5M10 12l3.5-3.5M4 15.5h12"
                          fill="none"
                          stroke="currentColor"
                          stroke-width="2"
                          stroke-linecap="round"
                          stroke-linejoin="round"
                        />
                      </svg>
                      Télécharger mon billet
                    </button>
                  } @else if (
                    registration.status === 'confirmed' || registration.status === 'paid'
                  ) {
                    <p class="ticket-preparing">
                      <span class="pulse" aria-hidden="true"></span>
                      <span>Billet en préparation : il arrive aussi par mail.</span>
                    </p>
                  }
                  @if (registration.status === 'pending_payment' && registration.checkoutUrl) {
                    @if (registration.paymentExpiresAt) {
                      <p class="ticket-expiry">
                        Place réservée jusqu'à
                        {{ registration.paymentExpiresAt | date: 'HH:mm' }}
                      </p>
                    }
                    <button
                      type="button"
                      class="btn btn-primary"
                      [disabled]="busy() === event.id"
                      [attr.aria-label]="'Payer ma place pour ' + event.title"
                      (click)="pay(registration)"
                    >
                      Payer
                    </button>
                  }
                  <button
                    type="button"
                    class="btn btn-danger"
                    [disabled]="busy() === event.id"
                    [attr.aria-label]="'Annuler mon inscription à ' + event.title"
                    (click)="cancel(event, registration)"
                  >
                    Annuler
                  </button>
                } @else {
                  <button
                    type="button"
                    class="btn btn-primary"
                    [disabled]="busy() === event.id || event.remainingPlaces === 0"
                    [attr.aria-busy]="busy() === event.id"
                    [attr.aria-label]="'S’inscrire à ' + event.title"
                    (click)="register(event)"
                  >
                    S'inscrire
                  </button>
                }
              </div>

              @if (errors()[event.id]; as message) {
                <p class="error" role="alert">{{ message }}</p>
              }
            </div>
          </li>
        } @empty {
          <li class="state state-empty">
            <svg class="state-icon" viewBox="0 0 64 64" aria-hidden="true">
              <path
                d="M8 20a4 4 0 0 1 4-4h40a4 4 0 0 1 4 4v6a6 6 0 0 0 0 12v6a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4v-6a6 6 0 0 0 0-12z"
                fill="var(--color-surface-2)"
                stroke="currentColor"
                stroke-width="2.5"
                stroke-dasharray="5 4"
              />
            </svg>
            <h2>Aucun événement pour le moment.</h2>
            <p class="muted">Revenez bientôt : l'association prépare les prochains rendez-vous.</p>
          </li>
        }
      </ul>
    }
  `,
})
export class EventList {
  private readonly service = inject(EventService);
  private readonly document = inject(DOCUMENT);
  private readonly toasts = inject(ToastService);

  /** Ticket 2 : ?payment=success|cancel, ajouté par Stripe au retour (liaison des query params par le routeur). */
  readonly payment = input<string>();

  /** Bannière de retour de Stripe fermée par l'utilisateur */
  protected readonly paymentBannerClosed = signal(false);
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

  /** Bouton « Réessayer » de l'état d'erreur : recharge simplement la page. */
  protected reload(): void {
    this.document.location.reload();
  }

  /** « Gratuit » ou « 15,00 € » */
  protected price(event: EventItem): string {
    if (!event.priceCents) {
      return 'Gratuit';
    }
    return EUROS.format(event.priceCents / 100);
  }

  /** Taux de remplissage de l'événement, en % arrondi (jauge). */
  protected fillPercent(event: EventItem): number {
    if (!event.capacity) {
      return 100;
    }
    return Math.round(((event.capacity - event.remainingPlaces) / event.capacity) * 100);
  }

  /** Couleur de la jauge : < 60 % vert, < 90 % orange, au-delà rouge. */
  protected fillLevel(event: EventItem): 'low' | 'mid' | 'high' {
    const percent = this.fillPercent(event);
    return percent < 60 ? 'low' : percent < 90 ? 'mid' : 'high';
  }

  protected register(event: EventItem): void {
    this.startAction(event);
    this.service.register(event).subscribe({
      next: (registration) => {
        // Événement payant : direction la page Stripe Checkout.
        if (registration.status === 'pending_payment' && registration.checkoutUrl) {
          this.pay(registration);
        } else {
          this.toasts.success(
            'Inscription confirmée',
            `Vous êtes inscrit à « ${event.title} ». Votre billet arrive par mail.`,
          );
          this.load();
        }
      },
      error: (error: unknown) => this.fail(event, error),
    });
  }

  protected pay(registration: Registration): void {
    if (registration.checkoutUrl) {
      this.toasts.info('Redirection vers le paiement…', 'Paiement sécurisé par Stripe.');
      this.document.location.assign(registration.checkoutUrl);
    }
  }

  /**
   * Ticket 3 : le PDF arrive en Blob (requête avec JWT), puis on simule un clic sur un lien
   * de téléchargement local ; l'URL temporaire est libérée juste après.
   */
  protected downloadTicket(event: EventItem, registration: Registration): void {
    this.startAction(event);
    this.service.downloadTicket(registration).subscribe({
      next: (pdf) => {
        const url = URL.createObjectURL(pdf);
        const link = this.document.createElement('a');
        link.href = url;
        link.download = `billet-${registration.id}.pdf`;
        link.click();
        URL.revokeObjectURL(url);
        this.toasts.success('Billet téléchargé', `${link.download} · ${event.title}`);
        this.busy.set(null);
      },
      error: (error: unknown) => {
        this.errors.update((errors) => ({ ...errors, [event.id]: ticketErrorMessage(error) }));
        this.busy.set(null);
      },
    });
  }

  protected cancel(event: EventItem, registration: Registration): void {
    this.startAction(event);
    this.service.cancel(registration).subscribe({
      next: () => {
        this.toasts.info('Inscription annulée', `Votre place pour « ${event.title} » est libérée.`);
        this.load();
      },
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

/**
 * Ticket 3 : la réponse d'erreur est binaire (responseType blob), on ne peut pas lire son « detail » :
 * le message est déduit du code HTTP.
 */
function ticketErrorMessage(error: unknown): string {
  if (error instanceof HttpErrorResponse && error.status === 404) {
    return 'Billet en cours de génération, réessayez dans quelques secondes.';
  }
  return 'Téléchargement du billet impossible pour le moment.';
}
