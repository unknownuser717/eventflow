import { TestBed } from '@angular/core/testing';
import {
  ActivatedRouteSnapshot,
  provideRouter,
  Router,
  RouterStateSnapshot,
  UrlTree,
} from '@angular/router';
import { provideHttpClient } from '@angular/common/http';
import { AuthService } from './auth.service';
import { scannerGuard } from './scanner.guard';

/** Faux JWT (signature non vérifiée côté front). */
function fakeToken(roles: string[]): string {
  const payload = btoa(
    JSON.stringify({ username: 'x@eventflow.test', roles, exp: Date.now() / 1000 + 3600 }),
  );
  return `header.${payload}.signature`;
}

describe('scannerGuard et rôles', () => {
  function setup(roles: string[] | null) {
    localStorage.clear();
    if (roles) {
      localStorage.setItem('eventflow.token', fakeToken(roles));
    }
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient()] });
    const result = TestBed.runInInjectionContext(() =>
      scannerGuard({} as ActivatedRouteSnapshot, { url: '/controle' } as RouterStateSnapshot),
    );
    return { result, auth: TestBed.inject(AuthService), router: TestBed.inject(Router) };
  }

  afterEach(() => localStorage.clear());

  it('laisse passer un bénévole ROLE_SCANNER', () => {
    const { result, auth } = setup(['ROLE_SCANNER', 'ROLE_USER']);

    expect(result).toBe(true);
    expect(auth.isScanner()).toBe(true);
    expect(auth.hasRole('ROLE_SCANNER')).toBe(true);
  });

  it('laisse passer un admin (le token ne contient pas la hiérarchie des rôles)', () => {
    const { result, auth } = setup(['ROLE_ADMIN', 'ROLE_USER']);

    expect(result).toBe(true);
    expect(auth.hasRole('ROLE_SCANNER')).toBe(false);
    expect(auth.isScanner()).toBe(true);
  });

  it('renvoie un simple participant vers /events', () => {
    const { result, router } = setup(['ROLE_USER']);

    expect(result).toBeInstanceOf(UrlTree);
    expect(router.serializeUrl(result as UrlTree)).toBe('/events');
  });

  it('refuse aussi un visiteur sans token', () => {
    const { result, auth } = setup(null);

    expect(result).toBeInstanceOf(UrlTree);
    expect(auth.isScanner()).toBe(false);
    expect(auth.hasRole('ROLE_USER')).toBe(false);
  });
});
