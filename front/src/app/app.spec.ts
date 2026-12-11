import { provideHttpClient } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Routes } from '@angular/router';
import { App } from './app';
import { routes as appRoutes } from './app.routes';

describe('App', () => {
  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter([]), provideHttpClient()],
    }).compileComponents();
  });

  it('affiche le nom de l’application', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const compiled = fixture.nativeElement as HTMLElement;
    expect(compiled.querySelector('.brand')?.textContent).toContain('EventFlow');
  });

  it('ne propose pas de déconnexion à un visiteur anonyme', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    expect((fixture.nativeElement as HTMLElement).querySelector('button')).toBeNull();
  });
});

/** Faux JWT (signature non vérifiée côté front) pour simuler un utilisateur connecté. */
function fakeToken(username: string, roles: string[]): string {
  const payload = btoa(JSON.stringify({ username, roles, exp: Date.now() / 1000 + 3600 }));
  return `header.${payload}.signature`;
}

describe('App · barre du haut connectée', () => {
  async function render(username: string, roles: string[], routes: Routes = []) {
    localStorage.setItem('eventflow.token', fakeToken(username, roles));
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter(routes), provideHttpClient()],
    }).compileComponents();
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    return { fixture, element: fixture.nativeElement as HTMLElement };
  }

  afterEach(() => localStorage.clear());

  it('affiche les initiales de l’utilisateur dans l’avatar', async () => {
    const { element } = await render('jean.dupont@eventflow.test', ['ROLE_USER']);

    expect(element.querySelector('.user-menu-trigger .avatar')?.textContent?.trim()).toBe('JD');
  });

  it('ouvre et referme le menu du compte (bouton, puis touche Échap)', async () => {
    const { fixture, element } = await render('user@eventflow.test', ['ROLE_USER']);
    const trigger = element.querySelector<HTMLButtonElement>('.user-menu-trigger')!;

    trigger.click();
    await fixture.whenStable();
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    expect(element.querySelector('.user-menu-panel')?.classList).toContain('is-open');

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await fixture.whenStable();
    expect(trigger.getAttribute('aria-expanded')).toBe('false');
  });

  it('déplie le menu mobile avec le bouton burger', async () => {
    const { fixture, element } = await render('user@eventflow.test', ['ROLE_USER']);
    const toggle = element.querySelector<HTMLButtonElement>('.topbar-toggle')!;

    toggle.click();
    await fixture.whenStable();

    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    expect(element.querySelector('#topbar-menu')?.classList).toContain('is-open');
  });

  it('n’affiche « Contrôle » qu’aux scanners et admins, et seulement si la page existe', async () => {
    const controle: Routes = [{ path: 'controle', children: [] }];

    const scanner = await render('scan@eventflow.test', ['ROLE_SCANNER'], controle);
    expect(scanner.element.querySelector('.nav')?.textContent).toContain('Contrôle');
    TestBed.resetTestingModule();

    const user = await render('user@eventflow.test', ['ROLE_USER'], controle);
    expect(user.element.querySelector('.nav')?.textContent).not.toContain('Contrôle');
    TestBed.resetTestingModule();

    const adminSansPage = await render('admin@eventflow.test', ['ROLE_ADMIN']);
    expect(adminSansPage.element.querySelector('.nav')?.textContent).not.toContain('Contrôle');
  });

  it('affiche « Contrôle » au scanner maintenant que la route /controle existe (ticket 4A)', async () => {
    const scanner = await render(
      'scanner@eventflow.test',
      ['ROLE_SCANNER', 'ROLE_USER'],
      appRoutes,
    );
    const link = Array.from(scanner.element.querySelectorAll<HTMLAnchorElement>('.nav-link')).find(
      (a) => a.textContent?.trim() === 'Contrôle',
    );
    expect(link?.getAttribute('href')).toBe('/controle');
    TestBed.resetTestingModule();

    const user = await render('user@eventflow.test', ['ROLE_USER'], appRoutes);
    expect(user.element.querySelector('.nav')?.textContent).not.toContain('Contrôle');
  });
});
