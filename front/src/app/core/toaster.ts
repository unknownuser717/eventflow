import { Component, inject } from '@angular/core';
import { ToastService } from './toast.service';

/** Pile de toasts en bas de l'écran. La région live est toujours présente pour que chaque ajout soit annoncé. */
@Component({
  selector: 'app-toaster',
  template: `
    <section class="toaster" aria-label="Notifications">
      <ol class="toaster-list" role="status" aria-live="polite">
        @for (toast of toasts.toasts(); track toast.id) {
          <li class="toast" [class]="'toast toast-' + toast.kind">
            <svg class="toast-icon" viewBox="0 0 24 24" aria-hidden="true">
              @switch (toast.kind) {
                @case ('success') {
                  <path
                    d="m5 12.5 4.5 4.5L19 7.5"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.5"
                  />
                }
                @case ('danger') {
                  <path d="M12 6v8m0 3.5v.5" stroke="currentColor" stroke-width="2.6" />
                }
                @default {
                  <path d="M12 11v7m0-11.5v.5" stroke="currentColor" stroke-width="2.6" />
                }
              }
            </svg>
            <div class="toast-text">
              <p class="toast-title">{{ toast.title }}</p>
              @if (toast.message) {
                <p class="toast-message">{{ toast.message }}</p>
              }
            </div>
            <button
              type="button"
              class="toast-close"
              aria-label="Fermer la notification"
              (click)="toasts.dismiss(toast.id)"
            >
              <svg viewBox="0 0 20 20" aria-hidden="true">
                <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="2" />
              </svg>
            </button>
          </li>
        }
      </ol>
    </section>
  `,
})
export class Toaster {
  protected readonly toasts = inject(ToastService);
}
