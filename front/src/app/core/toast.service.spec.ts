import { TestBed } from '@angular/core/testing';
import { TOAST_DURATION, ToastService } from './toast.service';

describe('ToastService', () => {
  let service: ToastService;

  beforeEach(() => {
    vi.useFakeTimers();
    service = TestBed.inject(ToastService);
  });

  afterEach(() => vi.useRealTimers());

  it('ajoute un toast avec son type, son titre et son message', () => {
    service.success('Inscription confirmée', 'Votre billet arrive par mail.');

    expect(service.toasts()).toEqual([
      {
        id: expect.any(Number),
        kind: 'success',
        title: 'Inscription confirmée',
        message: 'Votre billet arrive par mail.',
      },
    ]);
  });

  it('retire le toast automatiquement après la durée prévue', () => {
    service.info('Redirection vers le paiement');

    vi.advanceTimersByTime(TOAST_DURATION - 1);
    expect(service.toasts().length).toBe(1);
    vi.advanceTimersByTime(1);
    expect(service.toasts().length).toBe(0);
  });

  it('garde le toast affiché quand la durée vaut 0', () => {
    service.show('warning', 'Persistant', undefined, 0);

    vi.advanceTimersByTime(TOAST_DURATION * 10);
    expect(service.toasts().length).toBe(1);
  });

  it('ferme un toast précis à la demande', () => {
    const first = service.error('Erreur 1');
    service.error('Erreur 2');

    service.dismiss(first);

    expect(service.toasts().map((toast) => toast.title)).toEqual(['Erreur 2']);
  });

  it('n’affiche jamais plus de 4 toasts à la fois', () => {
    for (let i = 1; i <= 6; i++) {
      service.info(`Toast ${i}`);
    }

    expect(service.toasts().map((toast) => toast.title)).toEqual([
      'Toast 3',
      'Toast 4',
      'Toast 5',
      'Toast 6',
    ]);
  });
});
