import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { catchError, map, Observable, of, throwError } from 'rxjs';

/** Réponse de POST /api/tickets/{uuid}/scan (voir api/src/Controller/TicketScanController.php). */
interface ScanResponse {
  status: 'valid' | 'already_used' | 'unknown';
  event?: string;
  participant?: string;
  scannedAt?: string;
  firstScanAt?: string;
  firstScanBy?: string;
}

/** Résultat d'un scan, typé selon son état. */
export type ScanResult =
  | { status: 'valid'; uuid: string; event?: string; participant?: string; scannedAt?: string }
  | {
      status: 'already_used';
      uuid: string;
      event?: string;
      participant?: string;
      firstScanAt?: string;
      firstScanBy?: string;
    }
  | { status: 'unknown'; uuid: string }
  /** Réseau ou API injoignable : le scan doit être mis en file et rejoué plus tard. */
  | { status: 'offline'; uuid: string };

export type ScanStatus = ScanResult['status'];

const UUID = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i;

/**
 * Le QR code du billet contient l'UUID du billet (ticket 3). On accepte aussi un texte qui le contient
 * (URL, espaces copiés-collés) ; à défaut, le texte brut est envoyé et l'API répondra « inconnu ».
 */
export function extractTicketId(text: string): string {
  return (text.match(UUID)?.[0] ?? text).trim().toLowerCase();
}

/** Codes qui signifient « l'API n'est pas joignable » (réseau coupé, proxy ou serveur en panne). */
const OFFLINE_STATUSES = [0, 502, 503, 504];

@Injectable({ providedIn: 'root' })
export class ScanService {
  private readonly http = inject(HttpClient);

  /**
   * Ticket 4A : contrôle d'un billet. 200, 409 et 404 sont des réponses MÉTIER (valide, déjà utilisé,
   * inconnu), pas des erreurs. Hors ligne -> « offline ». 401 / 403 restent des erreurs : un scan
   * avec une session expirée ne doit pas être compté comme « inconnu ».
   */
  scan(rawId: string): Observable<ScanResult> {
    const uuid = extractTicketId(rawId);
    return this.http.post<ScanResponse>(`/api/tickets/${encodeURIComponent(uuid)}/scan`, null).pipe(
      map((body) => toResult(uuid, body)),
      catchError((error: unknown) => {
        if (error instanceof HttpErrorResponse) {
          if (error.status === 409 || error.status === 404) {
            return of(toResult(uuid, (error.error ?? { status: 'unknown' }) as ScanResponse));
          }
          if (OFFLINE_STATUSES.includes(error.status)) {
            return of<ScanResult>({ status: 'offline', uuid });
          }
        }
        return throwError(() => error);
      }),
    );
  }
}

function toResult(uuid: string, body: ScanResponse): ScanResult {
  switch (body.status) {
    case 'valid':
      return {
        status: 'valid',
        uuid,
        event: body.event,
        participant: body.participant,
        scannedAt: body.scannedAt,
      };
    case 'already_used':
      return {
        status: 'already_used',
        uuid,
        event: body.event,
        participant: body.participant,
        firstScanAt: body.firstScanAt,
        firstScanBy: body.firstScanBy,
      };
    default:
      return { status: 'unknown', uuid };
  }
}
