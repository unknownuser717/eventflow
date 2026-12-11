import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ToastService } from '../core/toast.service';
import { EventList } from './event-list';

const event = (id: number, remainingPlaces: number, priceCents = 0) => ({
  '@id': `/api/events/${id}`,
  id,
  title: `Événement ${id}`,
  description: null,
  startsAt: '2030-01-01T10:00:00+00:00',
  location: 'Salle 101',
  capacity: 3,
  remainingPlaces,
  priceCents,
});

describe('EventList', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [EventList],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });

  async function render(events = [event(1, 2), event(2, 0)], registrations: object[] = []) {
    const fixture = TestBed.createComponent(EventList);
    http.expectOne('/api/events').flush({ member: events, totalItems: events.length });
    http
      .expectOne('/api/registrations')
      .flush({ member: registrations, totalItems: registrations.length });
    await fixture.whenStable();
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  it('affiche les places restantes et l’état « Complet »', async () => {
    const cards = (await render()).querySelectorAll('.card');

    expect(cards[0].textContent).toContain('2 places restantes sur 3');
    expect(cards[1].textContent).toContain('Complet');
    expect(cards[1].querySelector('button')?.disabled).toBe(true);
  });

  it('affiche le message de l’API quand l’inscription est refusée', async () => {
    const element = await render();
    element.querySelector<HTMLButtonElement>('.card button')!.click();

    http
      .expectOne({ method: 'POST', url: '/api/registrations' })
      .flush(
        { detail: 'Complet : il ne reste plus aucune place pour cet événement.' },
        { status: 409, statusText: 'Conflict' },
      );
    http.expectOne('/api/events').flush({ member: [event(1, 0), event(2, 0)], totalItems: 2 });
    http.expectOne('/api/registrations').flush({ member: [], totalItems: 0 });
    TestBed.tick();

    expect(element.querySelector('.error')?.textContent).toContain('Complet : il ne reste plus');
  });

  it('affiche le prix et « Paiement en attente » avec les boutons Payer et Annuler', async () => {
    const pending = {
      '@id': '/api/registrations/7',
      id: 7,
      event: '/api/events/1',
      status: 'pending_payment',
      createdAt: '2030-01-01T09:00:00+00:00',
      checkoutUrl: 'https://checkout.stripe.com/c/pay/cs_test_123',
      paymentExpiresAt: '2030-01-01T09:35:00+00:00',
    };
    const cards = (await render([event(1, 2, 1500), event(2, 0)], [pending])).querySelectorAll(
      '.card',
    );

    expect(cards[0].querySelector('.price')?.textContent).toMatch(/15,00\s€/);
    expect(cards[1].querySelector('.price')?.textContent).toContain('Gratuit');
    expect(cards[0].querySelector('.badge-pending')?.textContent).toContain('Paiement en attente');
    const buttons = Array.from(cards[0].querySelectorAll('button')).map((b) =>
      b.textContent?.trim(),
    );
    expect(buttons).toEqual(['Payer', 'Annuler']);
  });

  it('affiche des squelettes pendant le chargement, annoncés aux lecteurs d’écran', () => {
    const fixture = TestBed.createComponent(EventList);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    expect(element.querySelector('[role="status"]')?.textContent).toContain(
      'Chargement des événements',
    );
    expect(element.querySelectorAll('.ticket-skeleton').length).toBe(3);
    http.expectOne('/api/events').flush({ member: [], totalItems: 0 });
    http.expectOne('/api/registrations').flush({ member: [], totalItems: 0 });
  });

  it('affiche un état vide quand il n’y a aucun événement', async () => {
    const element = await render([]);

    expect(element.querySelector('.state-empty')?.textContent).toContain(
      'Aucun événement pour le moment.',
    );
  });

  it('affiche un état d’erreur avec un bouton « Réessayer » quand l’API ne répond pas', async () => {
    const fixture = TestBed.createComponent(EventList);
    // forkJoin annule la requête des inscriptions dès que celle des événements échoue.
    const registrations = http.expectOne('/api/registrations');
    http.expectOne('/api/events').error(new ProgressEvent('error'));
    expect(registrations.cancelled).toBe(true);
    await fixture.whenStable();
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    expect(element.querySelector('.state-error .error')?.textContent).toContain(
      'Impossible de charger les événements',
    );
    expect(element.querySelector('.state-error button')?.textContent?.trim()).toBe('Réessayer');
  });

  it('colore la jauge selon le remplissage', async () => {
    const element = await render([event(1, 3), event(2, 1), event(3, 0)]);
    const levels = Array.from(element.querySelectorAll('.gauge')).map((g) =>
      g.getAttribute('data-level'),
    );

    expect(levels).toEqual(['low', 'mid', 'high']);
  });

  const registration = (status: string, ticketAvailable: boolean) => ({
    '@id': '/api/registrations/7',
    id: 7,
    event: '/api/events/1',
    status,
    createdAt: '2030-01-01T09:00:00+00:00',
    ticketAvailable,
  });

  it('affiche « Télécharger mon billet » et le télécharge en blob avec le JWT', async () => {
    const card = (await render([event(1, 2)], [registration('confirmed', true)])).querySelector(
      '.card',
    )!;
    const download = Array.from(card.querySelectorAll('button')).find(
      (b) => b.textContent?.trim() === 'Télécharger mon billet',
    );
    expect(download).toBeDefined();

    download!.click();

    // Passe par HttpClient (donc par l'intercepteur JWT), en binaire.
    const request = http.expectOne({ method: 'GET', url: '/api/registrations/7/ticket' });
    expect(request.request.responseType).toBe('blob');
  });

  it('affiche « Billet en préparation » tant que le billet d’une inscription payée n’existe pas', async () => {
    const card = (await render([event(1, 2, 1500)], [registration('paid', false)])).querySelector(
      '.card',
    )!;

    expect(card.textContent).toContain('Billet en préparation : il arrive aussi par mail.');
    expect(card.textContent).not.toContain('Télécharger mon billet');
  });
});

describe('EventList · notifications', () => {
  let http: HttpTestingController;
  let toasts: ToastService;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [EventList],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    toasts = TestBed.inject(ToastService);
  });

  const confirmed = {
    '@id': '/api/registrations/7',
    id: 7,
    event: '/api/events/1',
    status: 'confirmed',
    createdAt: '2030-01-01T09:00:00+00:00',
    ticketAvailable: true,
  };

  async function render(registrations: object[] = []) {
    const fixture = TestBed.createComponent(EventList);
    http.expectOne('/api/events').flush({ member: [event(1, 2)], totalItems: 1 });
    http
      .expectOne('/api/registrations')
      .flush({ member: registrations, totalItems: registrations.length });
    await fixture.whenStable();
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  function button(element: HTMLElement, label: string): HTMLButtonElement {
    return Array.from(element.querySelectorAll<HTMLButtonElement>('.card button')).find(
      (b) => b.textContent?.trim() === label,
    )!;
  }

  it('confirme l’inscription par un toast de succès', async () => {
    const element = await render();
    button(element, "S'inscrire").click();
    http.expectOne({ method: 'POST', url: '/api/registrations' }).flush(confirmed);

    expect(toasts.toasts()[0]).toMatchObject({ kind: 'success', title: 'Inscription confirmée' });
    expect(toasts.toasts()[0].message).toContain('Événement 1');
  });

  it('signale l’annulation par un toast', async () => {
    const element = await render([confirmed]);
    button(element, 'Annuler').click();
    http.expectOne({ method: 'DELETE', url: '/api/registrations/7' }).flush(null);

    expect(toasts.toasts()[0]).toMatchObject({ kind: 'info', title: 'Inscription annulée' });
  });

  it('signale le téléchargement du billet par un toast', async () => {
    URL.createObjectURL = vi.fn(() => 'blob:billet');
    URL.revokeObjectURL = vi.fn();
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => undefined);
    const element = await render([confirmed]);

    button(element, 'Télécharger mon billet').click();
    http.expectOne('/api/registrations/7/ticket').flush(new Blob(['%PDF']));

    expect(click).toHaveBeenCalled();
    expect(toasts.toasts()[0]).toMatchObject({ kind: 'success', title: 'Billet téléchargé' });
    expect(toasts.toasts()[0].message).toContain('billet-7.pdf');
    click.mockRestore();
  });

  it('n’ajoute pas de toast quand l’inscription échoue (l’erreur reste dans la carte)', async () => {
    const element = await render();
    button(element, "S'inscrire").click();
    http
      .expectOne({ method: 'POST', url: '/api/registrations' })
      .flush({ detail: 'Déjà inscrit.' }, { status: 409, statusText: 'Conflict' });

    expect(toasts.toasts()).toEqual([]);
  });
});
