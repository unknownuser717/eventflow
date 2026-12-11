import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule],
  template: `
    <div class="login-page">
      <section class="login-visual" aria-hidden="true">
        <div class="login-visual-text">
          <p class="login-kicker">Billetterie associative</p>
          <p class="login-tagline">Vos soirées, ateliers et concerts, un billet à la fois.</p>
        </div>
        <div class="ticket-stack">
          <div class="ticket-illu ticket-illu-back"></div>
          <div class="ticket-illu ticket-illu-mid"></div>
          <div class="ticket-illu ticket-illu-front">
            <span class="ticket-illu-day">12</span>
            <span class="ticket-illu-month">déc.</span>
            <span class="ticket-illu-line"></span>
            <span class="ticket-illu-line ticket-illu-line-short"></span>
          </div>
        </div>
      </section>

      <section class="login-panel">
        <h1>Connexion</h1>
        <p class="login-intro">Connectez-vous pour réserver vos places et retrouver vos billets.</p>

        <form [formGroup]="form" (ngSubmit)="submit()" class="login-form" novalidate>
          <div class="field">
            <label for="email">Email</label>
            <input
              id="email"
              class="input"
              type="email"
              formControlName="email"
              autocomplete="username"
              inputmode="email"
            />
          </div>

          <div class="field">
            <label for="password">Mot de passe</label>
            <div class="input-group">
              <input
                id="password"
                class="input"
                [type]="showPassword() ? 'text' : 'password'"
                formControlName="password"
                autocomplete="current-password"
              />
              <button
                type="button"
                class="btn btn-ghost btn-sm"
                [attr.aria-pressed]="showPassword()"
                (click)="showPassword.set(!showPassword())"
              >
                {{ showPassword() ? 'Masquer' : 'Afficher' }}
              </button>
            </div>
          </div>

          <!-- Région live toujours présente : le message inséré est annoncé par les lecteurs d'écran -->
          <div role="alert">
            @if (error()) {
              <div class="alert alert-danger">
                <svg class="alert-icon" viewBox="0 0 24 24" aria-hidden="true">
                  <circle
                    cx="12"
                    cy="12"
                    r="10"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                  />
                  <path d="M12 7v6m0 3.5v.5" stroke="currentColor" stroke-width="2.4" />
                </svg>
                <div>
                  <p class="alert-title">Connexion impossible</p>
                  <p>{{ error() }}</p>
                </div>
              </div>
            }
          </div>

          <button
            type="submit"
            class="btn btn-primary btn-lg btn-block"
            [disabled]="form.invalid || loading()"
            [attr.aria-busy]="loading()"
          >
            {{ loading() ? 'Connexion…' : 'Se connecter' }}
          </button>
        </form>

        <aside class="demo-accounts" aria-labelledby="demo-title">
          <h2 id="demo-title">Comptes de démo</h2>
          <p class="muted">Mot de passe : « password ». Cliquez pour pré-remplir.</p>
          <ul>
            @for (account of demoAccounts; track account.email) {
              <li>
                <button type="button" class="demo-account" (click)="useDemo(account.email)">
                  <span class="avatar" aria-hidden="true">{{ account.initial }}</span>
                  <span>
                    <span class="demo-account-email">{{ account.email }}</span>
                    <span class="muted">{{ account.role }}</span>
                  </span>
                </button>
              </li>
            }
          </ul>
        </aside>
      </section>
    </div>
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly loading = signal(false);
  protected readonly showPassword = signal(false);
  protected readonly demoAccounts = [
    { email: 'user@eventflow.test', role: 'Participant', initial: 'U' },
    { email: 'admin@eventflow.test', role: 'Administrateur', initial: 'A' },
  ];
  protected readonly error = signal<string | null>(null);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['user@eventflow.test', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  /** Pré-remplit le formulaire avec un compte de démo. */
  protected useDemo(email: string): void {
    this.form.setValue({ email, password: 'password' });
    this.error.set(null);
  }

  submit(): void {
    const { email, password } = this.form.getRawValue();
    this.loading.set(true);
    this.error.set(null);

    this.auth.login(email, password).subscribe({
      next: () => {
        const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl') ?? '/events';
        this.router.navigateByUrl(returnUrl);
      },
      error: (err: { status?: number }) => {
        this.loading.set(false);
        this.error.set(err.status === 401 ? 'Identifiants invalides.' : 'API injoignable.');
      },
    });
  }
}
