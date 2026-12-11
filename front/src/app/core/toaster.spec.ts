import { TestBed } from '@angular/core/testing';
import { Toaster } from './toaster';
import { ToastService } from './toast.service';

describe('Toaster', () => {
  async function render() {
    const fixture = TestBed.createComponent(Toaster);
    await fixture.whenStable();
    return { fixture, element: fixture.nativeElement as HTMLElement };
  }

  it('garde une région live vide quand il n’y a rien à annoncer', async () => {
    const { element } = await render();
    const region = element.querySelector('[aria-live="polite"]');

    expect(region).not.toBeNull();
    expect(region?.children.length).toBe(0);
    expect(element.querySelector('button')).toBeNull();
  });

  it('affiche les toasts avec leur style et les ferme au clic', async () => {
    const { fixture, element } = await render();
    TestBed.inject(ToastService).success('Billet téléchargé', 'billet-7.pdf');
    await fixture.whenStable();

    const toast = element.querySelector('.toast')!;
    expect(toast.classList).toContain('toast-success');
    expect(toast.textContent).toContain('Billet téléchargé');
    expect(toast.textContent).toContain('billet-7.pdf');

    element.querySelector<HTMLButtonElement>('.toast-close')!.click();
    await fixture.whenStable();
    expect(element.querySelector('.toast')).toBeNull();
  });
});
