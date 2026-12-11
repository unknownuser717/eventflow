import { Injectable, signal } from '@angular/core';

export type ToastKind = 'success' | 'info' | 'warning' | 'danger';

export interface Toast {
  id: number;
  kind: ToastKind;
  title: string;
  message?: string;
}

/** Durée d'affichage par défaut, en millisecondes. */
export const TOAST_DURATION = 5000;

/**
 * Notifications éphémères (« toasts ») : une simple liste dans un signal, affichée par <app-toaster>.
 * Chaque toast disparaît seul après `duration` ms (0 = reste affiché jusqu'à sa fermeture).
 */
@Injectable({ providedIn: 'root' })
export class ToastService {
  private readonly items = signal<Toast[]>([]);
  private nextId = 1;

  readonly toasts = this.items.asReadonly();

  show(kind: ToastKind, title: string, message?: string, duration = TOAST_DURATION): number {
    const id = this.nextId++;
    // Au plus 4 toasts à l'écran : les plus anciens laissent la place.
    this.items.update((toasts) => [...toasts, { id, kind, title, message }].slice(-4));
    if (duration > 0) {
      setTimeout(() => this.dismiss(id), duration);
    }
    return id;
  }

  success(title: string, message?: string): number {
    return this.show('success', title, message);
  }

  info(title: string, message?: string): number {
    return this.show('info', title, message);
  }

  error(title: string, message?: string): number {
    return this.show('danger', title, message);
  }

  dismiss(id: number): void {
    this.items.update((toasts) => toasts.filter((toast) => toast.id !== id));
  }
}
