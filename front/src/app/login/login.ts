import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule],
  template: `
    <h1>Connexion</h1>
    <form [formGroup]="form" (ngSubmit)="submit()" class="card login">
      <label for="email">Email</label>
      <input
        id="email"
        class="input"
        type="email"
        formControlName="email"
        autocomplete="username"
      />

      <label for="password">Mot de passe</label>
      <input
        id="password"
        class="input"
        type="password"
        formControlName="password"
        autocomplete="current-password"
      />

      @if (error()) {
        <p class="error" role="alert">{{ error() }}</p>
      }

      <button type="submit" class="btn btn-primary" [disabled]="form.invalid || loading()">
        {{ loading() ? 'Connexion…' : 'Se connecter' }}
      </button>
      <p class="muted">
        Comptes de démo : user&#64;eventflow.test / admin&#64;eventflow.test, mot de passe «
        password »
      </p>
    </form>
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['user@eventflow.test', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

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
