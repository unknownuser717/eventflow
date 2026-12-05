import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { authInterceptor } from './auth.interceptor';
import { AuthService } from './auth.service';

/** Fabrique un faux JWT (non signé) qui expire dans une heure. */
function fakeToken(): string {
  const payload = btoa(
    JSON.stringify({
      username: 'alice@eventflow.test',
      roles: ['ROLE_USER'],
      exp: Date.now() / 1000 + 3600,
    }),
  );
  return `header.${payload}.signature`;
}

describe('authInterceptor', () => {
  let http: HttpClient;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideRouter([{ path: '**', children: [] }]),
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpClient);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => httpTesting.verify());

  it("n'ajoute pas d'en-tête quand personne n'est connecté", () => {
    http.get('/api/events').subscribe();

    const req = httpTesting.expectOne('/api/events');
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({});
  });

  it('ajoute le JWT aux appels API après connexion', () => {
    const token = fakeToken();
    TestBed.inject(AuthService).login('alice@eventflow.test', 'password').subscribe();
    httpTesting.expectOne('/api/login').flush({ token });

    http.get('/api/events').subscribe();

    const req = httpTesting.expectOne('/api/events');
    expect(req.request.headers.get('Authorization')).toBe(`Bearer ${token}`);
    req.flush({});
  });

  it('déconnecte sur une réponse 401', () => {
    const auth = TestBed.inject(AuthService);
    auth.login('alice@eventflow.test', 'password').subscribe();
    httpTesting.expectOne('/api/login').flush({ token: fakeToken() });

    http.get('/api/events').subscribe({ error: () => undefined });
    httpTesting.expectOne('/api/events').flush(null, { status: 401, statusText: 'Unauthorized' });

    expect(auth.isAuthenticated()).toBe(false);
  });
});
