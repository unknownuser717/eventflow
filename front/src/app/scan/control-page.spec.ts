import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ControlPage, DEBOUNCE_MS, RESULT_MS } from './control-page';
import { SCAN_QUEUE_KEY } from './scan-queue.service';

const UUID = '0e50ebcd-cc4a-494d-adad-445993354e8e';
const URL = `/api/tickets/${UUID}/scan`;

describe('ControlPage', () => {
  let http: HttpTestingController;
  let fixture: ComponentFixture<ControlPage>;
  let element: HTMLElement;
  let vibrate: ReturnType<typeof vi.fn>;

  beforeEach(async () => {
    localStorage.clear();
    vibrate = vi.fn();
    Object.defineProperty(navigator, 'vibrate', { value: vibrate, configurable: true });
    TestBed.configureTestingModule({
      imports: [ControlPage],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ControlPage);
    element = fixture.nativeElement as HTMLElement;
    await fixture.whenStable();
  });

  afterEach(() => {
    vi.useRealTimers();
    localStorage.clear();
  });

  /** Saisie manuelle du code (secours quand la caméra ne marche pas). */
  async function typeAndSubmit(code: string) {
    const input = element.querySelector<HTMLInputElement>('#ticket-code')!;
    input.value = code;
    input.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    element.querySelector<HTMLButtonElement>('.scan-manual button[type="submit"]')!.click();
  }

  function screen(): HTMLElement | null {
    return element.querySelector('.scan-screen');
  }

  it('affiche un plein écran vert pour un billet valide, et vibre', async () => {
    await typeAndSubmit(UUID);
    http
      .expectOne(URL)
      .flush({ status: 'valid', participant: 'alice@eventflow.test', event: 'Concert' });
    await fixture.whenStable();

    expect(screen()?.classList).toContain('scan-ok');
    expect(screen()?.getAttribute('role')).toBe('alert');
    expect(screen()?.textContent).toContain('Billet valide');
    expect(screen()?.textContent).toContain('alice@eventflow.test');
    expect(vibrate).toHaveBeenCalledWith([80]);
  });

  it('affiche un plein écran orange avec l’heure du premier scan pour un billet déjà utilisé', async () => {
    await typeAndSubmit(UUID);
    http
      .expectOne(URL)
      .flush(
        { status: 'already_used', firstScanAt: '2026-12-12T19:02:11+00:00', firstScanBy: 'bob' },
        { status: 409, statusText: 'Conflict' },
      );
    await fixture.whenStable();

    expect(screen()?.classList).toContain('scan-warn');
    expect(screen()?.textContent).toContain('Déjà utilisé');
    expect(screen()?.textContent).toMatch(/Premier scan à \d\d:02:11/);
    expect(screen()?.textContent).toContain('par bob');
  });

  it('affiche un plein écran rouge pour un billet inconnu', async () => {
    await typeAndSubmit('pas-un-billet');
    http
      .expectOne('/api/tickets/pas-un-billet/scan')
      .flush({ status: 'unknown' }, { status: 404, statusText: 'Not Found' });
    await fixture.whenStable();

    expect(screen()?.classList).toContain('scan-ko');
    expect(screen()?.textContent).toContain('Billet inconnu');
  });

  it('revient au scan tout seul après environ 2 secondes', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    await typeAndSubmit(UUID);
    http.expectOne(URL).flush({ status: 'valid' });
    fixture.detectChanges();
    expect(screen()).not.toBeNull();

    vi.advanceTimersByTime(RESULT_MS - 1);
    fixture.detectChanges();
    expect(screen()).not.toBeNull();

    vi.advanceTimersByTime(1);
    fixture.detectChanges();
    expect(screen()).toBeNull();
  });

  it('ne fait qu’un appel quand la caméra relit le même QR code dans la seconde', async () => {
    const page = fixture.componentInstance;

    page.onDecode(UUID, 0);
    page.onDecode(UUID, 200); // relu pendant la requête
    http.expectOne(URL).flush({ status: 'valid' });
    await fixture.whenStable();
    element.querySelector<HTMLButtonElement>('.scan-screen button')!.click(); // « Scanner le suivant »

    page.onDecode(UUID, 200 + DEBOUNCE_MS - 1); // toujours devant la caméra
    http.expectNone(URL);

    page.onDecode(UUID, 200 + DEBOUNCE_MS - 1 + DEBOUNCE_MS + 1); // présenté à nouveau plus tard
    http.expectOne(URL).flush({ status: 'already_used' }, { status: 409, statusText: 'Conflict' });
  });

  it('met le scan en file quand le réseau est coupé et affiche le compteur', async () => {
    await typeAndSubmit(UUID);
    http.expectOne(URL).error(new ProgressEvent('error'));
    await fixture.whenStable();

    expect(screen()?.textContent).toContain('Hors ligne');
    expect(element.querySelector('.scan-pending')?.textContent).toMatch(/1\s+scan en attente/);
    expect(JSON.parse(localStorage.getItem(SCAN_QUEUE_KEY)!)).toEqual([
      { uuid: UUID, scannedAt: expect.any(String) },
    ]);
  });

  it('synchronise la file au retour du réseau et affiche le résultat dans l’historique', async () => {
    await typeAndSubmit(UUID);
    http.expectOne(URL).error(new ProgressEvent('error'));
    await fixture.whenStable();

    window.dispatchEvent(new Event('online'));
    http
      .expectOne(URL)
      .flush({ status: 'valid', participant: 'alice@eventflow.test', event: 'Concert' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(element.querySelector('.scan-pending')).toBeNull();
    const latest = element.querySelector('.scan-history-item')!;
    expect(latest.textContent).toContain('Valide');
    expect(latest.textContent).toContain('synchronisé');
  });

  it('ne plante pas si navigator.vibrate lève une exception', async () => {
    vibrate.mockImplementation(() => {
      throw new Error('vibration interdite');
    });
    await typeAndSubmit(UUID);
    http.expectOne(URL).flush({ status: 'valid' });
    await fixture.whenStable();

    expect(screen()?.classList).toContain('scan-ok');
  });
});
