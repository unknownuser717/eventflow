import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

/** Forme d'un Event renvoyé par l'API (voir api/src/Entity/Event.php). */
export interface EventItem {
  '@id': string;
  id: number;
  title: string;
  description: string | null;
  startsAt: string;
  location: string;
  capacity: number;
  remainingPlaces: number;
  /** Ticket 2 : prix en centimes (0 = gratuit) */
  priceCents: number;
}

/** Une inscription de l'utilisateur connecté (voir api/src/Entity/Registration.php). */
export interface Registration {
  '@id': string;
  id: number;
  /** IRI de l'événement, ex. "/api/events/3" */
  event: string;
  status: 'confirmed' | 'pending_payment' | 'paid';
  createdAt: string;
  /** Ticket 2 : page Stripe Checkout, tant que le paiement est en attente */
  checkoutUrl?: string | null;
  /** Ticket 2 : au-delà, la place réservée est rendue */
  paymentExpiresAt?: string | null;
  /** Ticket 3 : le billet PDF a été généré par le worker et peut être téléchargé */
  ticketAvailable?: boolean;
}

/** Collection au format JSON-LD / Hydra renvoyée par API Platform. */
interface HydraCollection<T> {
  member: T[];
  totalItems: number;
}

@Injectable({ providedIn: 'root' })
export class EventService {
  private readonly http = inject(HttpClient);

  list(): Observable<EventItem[]> {
    return this.http
      .get<HydraCollection<EventItem>>('/api/events')
      .pipe(map((collection) => collection.member));
  }

  /** Uniquement MES inscriptions (filtrées côté API). */
  myRegistrations(): Observable<Registration[]> {
    return this.http
      .get<HydraCollection<Registration>>('/api/registrations')
      .pipe(map((collection) => collection.member));
  }

  register(event: EventItem): Observable<Registration> {
    return this.http.post<Registration>('/api/registrations', { event: event['@id'] });
  }

  cancel(registration: Registration): Observable<void> {
    return this.http.delete<void>(registration['@id']);
  }

  /**
   * Ticket 3 : billet PDF. Passe par HttpClient pour que l'intercepteur ajoute le JWT :
   * un simple lien <a href> n'enverrait pas le token et recevrait un 401.
   */
  downloadTicket(registration: Registration): Observable<Blob> {
    return this.http.get(`${registration['@id']}/ticket`, { responseType: 'blob' });
  }
}

/**
 * Extrait le message lisible d'une erreur API Platform (champ "detail").
 * Les 503 (paiement indisponible, ticket 2) portent aussi un message prévu pour l'utilisateur.
 */
export function apiErrorMessage(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    const body = error.error as { detail?: string; description?: string } | null;
    const message = body?.detail ?? body?.description;
    if (message && (error.status < 500 || error.status === 503)) {
      return message;
    }
    if (error.status === 0) {
      return "Impossible de joindre l'API. Réessayez dans un instant.";
    }
  }
  return 'Une erreur inattendue est survenue. Réessayez plus tard.';
}
