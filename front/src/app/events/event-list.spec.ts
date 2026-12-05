import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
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
