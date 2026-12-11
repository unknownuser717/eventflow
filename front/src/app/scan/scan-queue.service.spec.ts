import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { SCAN_QUEUE_KEY, ScanQueue } from './scan-queue.service';

const A = '0e50ebcd-cc4a-494d-adad-445993354e8e';
const B = '3cb3ab54-3e8c-47bc-92e5-2e4ff26e17df';

describe('ScanQueue (mode hors-ligne)', () => {
  let http: HttpTestingController;

  function setup(): ScanQueue {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    return TestBed.inject(ScanQueue);
  }

  /** Laisse les promesses de la synchronisation avancer entre deux réponses HTTP. */
  const tick = () => new Promise((resolve) => setTimeout(resolve));

  beforeEach(() => localStorage.clear());
  afterEach(() => {
    vi.restoreAllMocks();
    localStorage.clear();
  });

  it('mémorise les scans en attente dans localStorage, sans doublon', () => {
    const queue = setup();

    queue.enqueue(A, '2026-12-12T19:00:00.000Z');
    queue.enqueue(A);
    queue.enqueue(B, '2026-12-12T19:00:05.000Z');

    expect(queue.pending().map((scan) => scan.uuid)).toEqual([A, B]);
    expect(JSON.parse(localStorage.getItem(SCAN_QUEUE_KEY)!)).toEqual([
      { uuid: A, scannedAt: '2026-12-12T19:00:00.000Z' },
      { uuid: B, scannedAt: '2026-12-12T19:00:05.000Z' },
    ]);
  });

  it('retrouve la file après un rechargement de la page', () => {
    localStorage.setItem(SCAN_QUEUE_KEY, JSON.stringify([{ uuid: A, scannedAt: 'x' }]));

    expect(setup().pending()).toEqual([{ uuid: A, scannedAt: 'x' }]);
  });

  it('continue de fonctionner en mémoire si localStorage est indisponible', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new DOMException('quota', 'QuotaExceededError');
    });
    const queue = setup();

    expect(() => queue.enqueue(A)).not.toThrow();
    expect(queue.pending().length).toBe(1);
  });

  it('synchronise automatiquement au retour du réseau et remplit l’historique', async () => {
    const queue = setup();
    queue.enqueue(A, '2026-12-12T19:00:00.000Z');
    queue.enqueue(B, '2026-12-12T19:00:05.000Z');

    window.dispatchEvent(new Event('online'));

    http
      .expectOne(`/api/tickets/${A}/scan`)
      .flush({ status: 'valid', participant: 'alice@eventflow.test', event: 'Concert' });
    await tick();
    http
      .expectOne(`/api/tickets/${B}/scan`)
      .flush(
        { status: 'already_used', firstScanAt: '2026-12-12T18:59:00+00:00' },
        { status: 409, statusText: 'Conflict' },
      );
    await tick();

    expect(queue.pending()).toEqual([]);
    expect(JSON.parse(localStorage.getItem(SCAN_QUEUE_KEY)!)).toEqual([]);
    expect(
      queue.history().map((entry) => [entry.uuid, entry.status, entry.synced, entry.at]),
    ).toEqual([
      [B, 'already_used', true, '2026-12-12T19:00:05.000Z'],
      [A, 'valid', true, '2026-12-12T19:00:00.000Z'],
    ]);
  });

  it('s’arrête et garde les scans restants si le réseau est encore coupé', async () => {
    const queue = setup();
    queue.enqueue(A);
    queue.enqueue(B);

    const sync = queue.sync();
    http.expectOne(`/api/tickets/${A}/scan`).error(new ProgressEvent('error'));

    expect(await sync).toBe(0);
    http.expectNone(`/api/tickets/${B}/scan`);
    expect(queue.pending().map((scan) => scan.uuid)).toEqual([A, B]);
    expect(queue.syncing()).toBe(false);
  });
});
