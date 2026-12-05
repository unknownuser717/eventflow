import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { EventList } from './event-list';

const event = (id: number, remainingPlaces: number) => ({
  '@id': `/api/events/${id}`,
  id,
  title: `Événement ${id}`,
  description: null,
  startsAt: '2030-01-01T10:00:00+00:00',
  location: 'Salle 101',
  capacity: 3,
  remainingPlaces,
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

  async function render() {
    const fixture = TestBed.createComponent(EventList);
    http.expectOne('/api/events').flush({ member: [event(1, 2), event(2, 0)], totalItems: 2 });
    http.expectOne('/api/registrations').flush({ member: [], totalItems: 0 });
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
});
