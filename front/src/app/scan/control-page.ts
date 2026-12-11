import { DatePipe, DOCUMENT } from '@angular/common';
import {
  afterNextRender,
  Component,
  DestroyRef,
  ElementRef,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import type QrScanner from 'qr-scanner';
import { ScanQueue } from './scan-queue.service';
import { extractTicketId, ScanResult, ScanService, ScanStatus } from './scan.service';

/** Le même QR code relu pendant cette durée ne déclenche pas de nouvel appel (anti-rebond). */
export const DEBOUNCE_MS = 1000;
/** Durée d'affichage du résultat plein écran avant de revenir au scan. */
export const RESULT_MS = 2000;

type CameraState = 'starting' | 'active' | 'denied' | 'unavailable' | 'insecure';

/** Vibrations courtes et distinctes : on sent le résultat sans regarder l'écran. */
const VIBRATIONS: Record<ScanStatus, number[]> = {
  valid: [80],
  already_used: [60, 60, 60],
  unknown: [250, 100, 250],
  offline: [40, 40, 40],
};

/**
 * Ticket 4A : page « Contrôle » (bénévoles à l'entrée, sur téléphone).
 * Caméra arrière -> QR code (UUID du billet) -> POST /api/tickets/{uuid}/scan -> plein écran
 * vert (valide), orange (déjà utilisé ou hors ligne) ou rouge (inconnu) pendant 2 s, puis retour au scan.
 * Saisie manuelle en secours ; scans hors ligne mis en file (ScanQueue) et rejoués au retour du réseau.
 */
@Component({
  selector: 'app-control-page',
  imports: [DatePipe],
  host: {
    '(window:online)': 'online.set(true)',
    '(window:offline)': 'online.set(false)',
  },
  template: `
    <header class="page-header control-header">
      <div>
        <p class="page-kicker">Entrée</p>
        <h1>Contrôle des billets</h1>
        <p class="page-subtitle">Présentez le QR code du billet devant la caméra.</p>
      </div>
      <p class="badge" [class.badge-registered]="online()" [class.badge-pending]="!online()">
        {{ online() ? 'En ligne' : 'Hors ligne' }}
      </p>
    </header>

    <div aria-live="polite">
      @if (queue.pending().length; as count) {
        <p class="scan-pending">
          <span class="scan-pending-count">{{ count }}</span>
          scan{{ count > 1 ? 's' : '' }} en attente
          @if (queue.syncing()) {
            <span class="visually-hidden">, synchronisation en cours</span>
          }
        </p>
      }
    </div>

    <section class="scan-camera" aria-label="Caméra">
      <div class="scan-video-frame" [class.is-active]="camera() === 'active'">
        <video #video class="scan-video" muted playsinline></video>
        @if (camera() === 'starting') {
          <p class="scan-camera-status">Démarrage de la caméra…</p>
        }
      </div>

      @switch (camera()) {
        @case ('denied') {
          <div class="alert alert-warning" role="alert">
            <div>
              <p class="alert-title">Accès à la caméra refusé</p>
              <p>
                Autorisez la caméra dans les réglages du navigateur (icône du cadenas dans la barre
                d'adresse), puis réessayez. En attendant, saisissez le code du billet ci-dessous.
              </p>
            </div>
          </div>
        }
        @case ('insecure') {
          <div class="alert alert-warning" role="alert">
            <div>
              <p class="alert-title">Caméra indisponible sans HTTPS</p>
              <p>
                Le navigateur n'ouvre la caméra que sur une connexion sécurisée (ou sur localhost).
                Utilisez la saisie manuelle ci-dessous.
              </p>
            </div>
          </div>
        }
        @case ('unavailable') {
          <div class="alert" role="status">
            <div>
              <p class="alert-title">Aucune caméra disponible</p>
              <p>Saisissez le code imprimé sous le QR code du billet.</p>
            </div>
          </div>
        }
      }
      @if (camera() === 'denied' || camera() === 'unavailable') {
        <button type="button" class="btn btn-secondary" (click)="startCamera()">
          Réessayer la caméra
        </button>
      }
    </section>

    <form class="scan-manual" (submit)="submitManual($event)">
      <div class="field">
        <label for="ticket-code">Code du billet</label>
        <input
          id="ticket-code"
          class="input"
          type="text"
          inputmode="text"
          autocomplete="off"
          autocapitalize="off"
          spellcheck="false"
          placeholder="ex. 0e50ebcd-cc4a-494d-adad-445993354e8e"
          aria-describedby="ticket-code-hint"
          [value]="manualCode()"
          (input)="manualCode.set($any($event.target).value)"
        />
        <p class="field-hint" id="ticket-code-hint">
          En secours : le code est imprimé sous le QR code du billet.
        </p>
      </div>
      <button type="submit" class="btn btn-primary" [disabled]="!manualCode().trim() || busy()">
        Valider
      </button>
    </form>

    @if (error(); as message) {
      <p class="error" role="alert">{{ message }}</p>
    }

    <section class="scan-history" aria-labelledby="history-title">
      <h2 id="history-title">Derniers scans</h2>
      @if (queue.history().length === 0) {
        <p class="muted">Aucun scan pour le moment.</p>
      } @else {
        <ol class="scan-history-list">
          @for (entry of queue.history(); track entry.id) {
            <li class="scan-history-item">
              <time class="scan-history-time" [attr.datetime]="entry.at">{{
                entry.at | date: 'HH:mm:ss'
              }}</time>
              <span [class]="'badge ' + badgeClass(entry.status)">{{ label(entry.status) }}</span>
              <span class="scan-history-who">
                {{ entry.participant ?? entry.uuid }}
                @if (entry.event) {
                  <span class="muted">· {{ entry.event }}</span>
                }
              </span>
              @if (entry.synced) {
                <span class="muted scan-history-synced">synchronisé</span>
              }
            </li>
          }
        </ol>
      }
    </section>

    @if (result(); as r) {
      <div
        class="scan-screen"
        [class.scan-ok]="r.status === 'valid'"
        [class.scan-warn]="r.status === 'already_used' || r.status === 'offline'"
        [class.scan-ko]="r.status === 'unknown'"
        role="alert"
      >
        <svg class="scan-icon" viewBox="0 0 64 64" aria-hidden="true">
          <circle cx="32" cy="32" r="29" fill="none" stroke="currentColor" stroke-width="4" />
          @switch (r.status) {
            @case ('valid') {
              <path d="m18 33 9 9 19-20" fill="none" stroke="currentColor" stroke-width="6" />
            }
            @case ('unknown') {
              <path d="m21 21 22 22m0-22L21 43" stroke="currentColor" stroke-width="6" />
            }
            @default {
              <path d="M32 16v20m0 8v4" stroke="currentColor" stroke-width="6" />
            }
          }
        </svg>
        @switch (r.status) {
          @case ('valid') {
            <p class="scan-title">Billet valide</p>
            <p class="scan-detail">{{ r.participant }}</p>
            <p>{{ r.event }}</p>
          }
          @case ('already_used') {
            <p class="scan-title">Déjà utilisé</p>
            <p class="scan-detail">
              Premier scan à {{ r.firstScanAt | date: 'HH:mm:ss' }}
              @if (r.firstScanBy) {
                par {{ r.firstScanBy }}
              }
            </p>
            <p>{{ r.participant }} · {{ r.event }}</p>
          }
          @case ('unknown') {
            <p class="scan-title">Billet inconnu</p>
            <p class="scan-detail">Ce code ne correspond à aucun billet valide.</p>
          }
          @case ('offline') {
            <p class="scan-title">Hors ligne</p>
            <p class="scan-detail">Scan enregistré : il sera vérifié au retour du réseau.</p>
          }
        }
        <button type="button" class="btn btn-ink btn-lg" (click)="dismiss()">
          Scanner le suivant
        </button>
      </div>
    }
  `,
})
export class ControlPage {
  private readonly scans = inject(ScanService);
  protected readonly queue = inject(ScanQueue);
  private readonly window = inject(DOCUMENT).defaultView;
  private readonly video = viewChild<ElementRef<HTMLVideoElement>>('video');

  protected readonly camera = signal<CameraState>('starting');
  protected readonly result = signal<ScanResult | null>(null);
  protected readonly online = signal(this.window?.navigator.onLine ?? true);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly manualCode = signal('');

  private scanner: QrScanner | null = null;
  private hideTimer?: ReturnType<typeof setTimeout>;
  private lastCode = '';
  private lastSeenAt = 0;

  constructor() {
    afterNextRender(() => void this.startCamera());
    inject(DestroyRef).onDestroy(() => {
      this.scanner?.destroy();
      clearTimeout(this.hideTimer);
    });
    // Des scans faits hors ligne lors d'une visite précédente ? On les rejoue dès l'ouverture.
    void this.queue.sync();
  }

  /**
   * Lecture d'un QR code par la caméra (plusieurs fois par seconde tant qu'il est visible).
   * Anti-rebond glissant : tant que le même code est relu moins d'une seconde après sa dernière
   * lecture, aucun nouvel appel. Le billet doit quitter le champ de la caméra pour être rescanné.
   */
  onDecode(text: string, now = Date.now()): void {
    if (text === this.lastCode && now - this.lastSeenAt < DEBOUNCE_MS) {
      this.lastSeenAt = now;
      return;
    }
    if (this.busy() || this.result() !== null) {
      return; // un résultat est affiché : on ne mémorise pas ce code, il sera relu ensuite
    }
    this.lastCode = text;
    this.lastSeenAt = now;
    this.check(text);
  }

  protected submitManual(event: Event): void {
    event.preventDefault();
    const code = this.manualCode().trim();
    if (code && !this.busy()) {
      this.check(code);
    }
  }

  protected dismiss(): void {
    clearTimeout(this.hideTimer);
    this.result.set(null);
  }

  async startCamera(): Promise<void> {
    const video = this.video()?.nativeElement;
    if (!this.window?.isSecureContext) {
      this.camera.set('insecure');
      return;
    }
    if (!video || !this.window.navigator.mediaDevices?.getUserMedia) {
      this.camera.set('unavailable');
      return;
    }
    this.camera.set('starting');
    try {
      // Chargée à la demande : la bibliothèque n'alourdit pas le reste de l'application.
      const { default: Scanner } = await import('qr-scanner');
      this.scanner?.destroy();
      this.scanner = new Scanner(video, (decoded) => this.onDecode(decoded.data), {
        preferredCamera: 'environment', // caméra arrière par défaut
        highlightScanRegion: true,
        highlightCodeOutline: true,
        maxScansPerSecond: 8,
        returnDetailedScanResult: true,
      });
      await this.scanner.start();
      this.camera.set('active');
    } catch (error) {
      this.scanner?.destroy();
      this.scanner = null;
      this.camera.set(isPermissionDenied(error) ? 'denied' : 'unavailable');
    }
  }

  protected label(status: ScanStatus): string {
    return {
      valid: 'Valide',
      already_used: 'Déjà utilisé',
      unknown: 'Inconnu',
      offline: 'En attente',
    }[status];
  }

  protected badgeClass(status: ScanStatus): string {
    return {
      valid: 'badge-registered',
      already_used: 'badge-pending',
      unknown: 'badge-full',
      offline: '',
    }[status];
  }

  private check(raw: string): void {
    const uuid = extractTicketId(raw);
    this.busy.set(true);
    this.error.set(null);
    this.scans.scan(uuid).subscribe({
      next: (result) => {
        if (result.status === 'offline') {
          this.queue.enqueue(uuid);
        }
        this.queue.record(result);
        this.manualCode.set('');
        this.show(result);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        // 401 : l'intercepteur renvoie déjà vers la connexion. 403 : compte sans le rôle scanner.
        this.error.set(
          error instanceof HttpErrorResponse && error.status === 403
            ? 'Ce compte ne peut pas contrôler les billets.'
            : 'Contrôle impossible pour le moment. Réessayez.',
        );
        this.busy.set(false);
      },
    });
  }

  private show(result: ScanResult): void {
    clearTimeout(this.hideTimer);
    this.result.set(result);
    vibrate(this.window?.navigator, VIBRATIONS[result.status]);
    this.hideTimer = setTimeout(() => this.result.set(null), RESULT_MS);
  }
}

/** navigator.vibrate n'existe pas partout (iOS, ordinateurs) et peut lever une exception. */
function vibrate(navigator: Navigator | undefined, pattern: number[]): void {
  try {
    navigator?.vibrate?.(pattern);
  } catch {
    // Pas de vibration : le retour visuel suffit.
  }
}

/** Refus de l'utilisateur (ou de la politique du navigateur) plutôt qu'absence de caméra. */
function isPermissionDenied(error: unknown): boolean {
  const name = (error as { name?: string } | null)?.name;
  return name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError';
}
