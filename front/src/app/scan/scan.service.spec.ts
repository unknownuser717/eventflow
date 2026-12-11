import { HttpErrorResponse, provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { firstValueFrom } from 'rxjs';
import { extractTicketId, ScanService } from './scan.service';

const UUID = '0e50ebcd-cc4a-494d-adad-445993354e8e';
const URL = `/api/tickets/${UUID}/scan`;

describe('ScanService', () => {
  let service: ScanService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(ScanService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('renvoie « valid » avec l’événement et le participant (200)', async () => {
    const result = firstValueFrom(service.scan(UUID));
    const request = http.expectOne(URL);
    expect(request.request.method).toBe('POST');
    request.flush({
      status: 'valid',
      event: 'Concert',
      participant: 'alice@eventflow.test',
      scannedAt: '2026-12-12T19:02:11+00:00',
    });

    expect(await result).toEqual({
      status: 'valid',
      uuid: UUID,
      event: 'Concert',
      participant: 'alice@eventflow.test',
      scannedAt: '2026-12-12T19:02:11+00:00',
    });
  });

  it('renvoie « already_used » avec l’heure du premier scan (409)', async () => {
    const result = firstValueFrom(service.scan(UUID));
    http.expectOne(URL).flush(
      {
        status: 'already_used',
        firstScanAt: '2026-12-12T19:02:11+00:00',
        firstScanBy: 'scanner@eventflow.test',
      },
      { status: 409, statusText: 'Conflict' },
    );

    expect(await result).toMatchObject({
      status: 'already_used',
      firstScanAt: '2026-12-12T19:02:11+00:00',
      firstScanBy: 'scanner@eventflow.test',
    });
  });

  it('renvoie « unknown » pour un billet inconnu (404)', async () => {
    const result = firstValueFrom(service.scan(UUID));
    http.expectOne(URL).flush({ status: 'unknown' }, { status: 404, statusText: 'Not Found' });

    expect(await result).toEqual({ status: 'unknown', uuid: UUID });
  });

  it('renvoie « offline » quand le réseau est coupé ou l’API indisponible', async () => {
    const networkDown = firstValueFrom(service.scan(UUID));
    http.expectOne(URL).error(new ProgressEvent('error'));
    expect(await networkDown).toEqual({ status: 'offline', uuid: UUID });

    const unavailable = firstValueFrom(service.scan(UUID));
    http.expectOne(URL).flush('', { status: 503, statusText: 'Service Unavailable' });
    expect(await unavailable).toEqual({ status: 'offline', uuid: UUID });
  });

  it('laisse passer les erreurs d’autorisation (403) : ce n’est ni « inconnu » ni « hors ligne »', async () => {
    const result = firstValueFrom(service.scan(UUID));
    http.expectOne(URL).flush({}, { status: 403, statusText: 'Forbidden' });

    await expect(result).rejects.toBeInstanceOf(HttpErrorResponse);
  });

  it('extrait l’UUID du contenu du QR code', () => {
    expect(extractTicketId(`  ${UUID.toUpperCase()} `)).toBe(UUID);
    expect(extractTicketId(`https://eventflow.test/billet/${UUID}`)).toBe(UUID);
    expect(extractTicketId('pas-un-billet')).toBe('pas-un-billet');
  });
});
