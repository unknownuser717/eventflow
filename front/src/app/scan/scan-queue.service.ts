import { DOCUMENT } from '@angular/common';
import { DestroyRef, inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ScanResult, ScanService, ScanStatus } from './scan.service';

/** Un scan fait hors ligne, en attente d'envoi à l'API. */
export interface PendingScan {
  uuid: string;
  /** Heure du scan à l'entrée (ISO 8601), pour l'historique */
  scannedAt: string;
}

/** Une ligne de l'historique affiché sur la page de contrôle. */
export interface ScanHistoryEntry {
  id: number;
  uuid: string;
  status: ScanStatus;
  /** Heure du scan (ISO 8601) */
  at: string;
  /** true : scan fait hors ligne puis envoyé au retour du réseau */
  synced: boolean;
  event?: string;
  participant?: string;
  firstScanAt?: string;
}

export const SCAN_QUEUE_KEY = 'eventflow.scan-queue';
const HISTORY_SIZE = 20;

/**
 * Ticket 4A, mode hors-ligne (wifi de salle capricieux) :
 * - un scan qui n'a pas pu joindre l'API est mémorisé dans localStorage (survit à un rechargement) ;
 * - la file est rejouée automatiquement à l'événement « online » du navigateur (et à l'ouverture de la page) ;
 * - chaque résultat, direct ou synchronisé, rejoint un petit historique.
 *
 * localStorage peut être indisponible (navigation privée, quota, stockage bloqué) : chaque accès est
 * dans un try/catch, et la file reste alors en mémoire le temps de la session.
 */
@Injectable({ providedIn: 'root' })
export class ScanQueue {
  private readonly scans = inject(ScanService);
  private nextId = 1;

  readonly pending = signal<PendingScan[]>(readQueue());
  readonly history = signal<ScanHistoryEntry[]>([]);
  readonly syncing = signal(false);

  constructor() {
    const window = inject(DOCUMENT).defaultView;
    const onOnline = () => void this.sync();
    window?.addEventListener('online', onOnline);
    inject(DestroyRef).onDestroy(() => window?.removeEventListener('online', onOnline));
  }

  /** Met un scan en attente. Un billet déjà en file n'y est pas ajouté deux fois. */
  enqueue(uuid: string, scannedAt = new Date().toISOString()): void {
    if (this.pending().some((scan) => scan.uuid === uuid)) {
      return;
    }
    this.pending.update((queue) => [...queue, { uuid, scannedAt }]);
    this.save();
  }

  /** Ajoute un résultat en tête de l'historique. */
  record(result: ScanResult, at = new Date().toISOString(), synced = false): void {
    const entry: ScanHistoryEntry = {
      id: this.nextId++,
      uuid: result.uuid,
      status: result.status,
      at,
      synced,
    };
    if (result.status === 'valid' || result.status === 'already_used') {
      entry.event = result.event;
      entry.participant = result.participant;
    }
    if (result.status === 'already_used') {
      entry.firstScanAt = result.firstScanAt;
    }
    this.history.update((history) => [entry, ...history].slice(0, HISTORY_SIZE));
  }

  /**
   * Rejoue la file, dans l'ordre des scans, un par un. S'arrête au premier échec réseau
   * (on est encore hors ligne) ou d'authentification : les scans restants sont conservés.
   * @return nombre de scans synchronisés
   */
  async sync(): Promise<number> {
    if (this.syncing() || this.pending().length === 0) {
      return 0;
    }
    this.syncing.set(true);
    let done = 0;
    try {
      for (const scan of [...this.pending()]) {
        const result = await firstValueFrom(this.scans.scan(scan.uuid));
        if (result.status === 'offline') {
          break;
        }
        this.pending.update((queue) => queue.filter((item) => item.uuid !== scan.uuid));
        this.save();
        this.record(result, scan.scannedAt, true);
        done++;
      }
    } catch {
      // 401 / 403 / erreur inattendue : on garde la file intacte pour une prochaine tentative.
    } finally {
      this.syncing.set(false);
    }
    return done;
  }

  private save(): void {
    try {
      localStorage.setItem(SCAN_QUEUE_KEY, JSON.stringify(this.pending()));
    } catch {
      // Stockage indisponible : la file reste en mémoire.
    }
  }
}

function readQueue(): PendingScan[] {
  try {
    const raw = JSON.parse(localStorage.getItem(SCAN_QUEUE_KEY) ?? '[]') as unknown;
    return Array.isArray(raw)
      ? raw.filter((item): item is PendingScan => typeof item?.uuid === 'string')
      : [];
  } catch {
    return [];
  }
}
