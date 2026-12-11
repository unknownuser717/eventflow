import { Component, computed, ElementRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { AuthService } from './core/auth.service';
import { Toaster } from './core/toaster';

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, Toaster],
  templateUrl: './app.html',
  host: {
    '(document:keydown.escape)': 'closeMenus()',
    '(document:click)': 'onDocumentClick($event)',
  },
})
export class App {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);

  protected readonly year = new Date().getFullYear();

  /** Menu mobile (burger) déplié */
  protected readonly menuOpen = signal(false);
  /** Menu utilisateur (avatar) déplié */
  protected readonly userMenuOpen = signal(false);

  /** « jean.dupont@… » -> « JD », « user@… » -> « U » */
  protected readonly initials = computed(() => {
    const local = (this.auth.email() ?? '').split('@')[0];
    const parts = local.split(/[._-]+/).filter(Boolean);
    return (parts.length > 1 ? parts[0][0] + parts[1][0] : local.slice(0, 1)).toUpperCase();
  });

  /**
   * Lien « Contrôle » (ticket 4) : réservé aux rôles ROLE_SCANNER et ROLE_ADMIN,
   * et affiché seulement quand la route /controle existe.
   */
  protected readonly showControl = computed(() => {
    const roles = this.auth.payload()?.roles ?? [];
    const allowed = roles.includes('ROLE_SCANNER') || roles.includes('ROLE_ADMIN');
    return allowed && this.router.config.some((route) => route.path === 'controle');
  });

  constructor() {
    this.router.events
      .pipe(
        filter((event) => event instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe(() => this.closeMenus());
  }

  toggleMenu(): void {
    this.menuOpen.update((open) => !open);
  }

  toggleUserMenu(): void {
    this.userMenuOpen.update((open) => !open);
  }

  closeMenus(): void {
    this.menuOpen.set(false);
    this.userMenuOpen.set(false);
  }

  /** Un clic en dehors du menu utilisateur le referme. */
  onDocumentClick(event: MouseEvent): void {
    const menu = this.host.nativeElement.querySelector('.user-menu');
    if (menu && !menu.contains(event.target as Node)) {
      this.userMenuOpen.set(false);
    }
  }

  logout(): void {
    this.closeMenus();
    this.auth.logout();
    this.router.navigate(['/login']);
  }
}
