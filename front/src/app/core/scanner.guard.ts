import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

/**
 * Ticket 4A : page « Contrôle » réservée aux bénévoles (ROLE_SCANNER) et aux admins.
 * Les autres utilisateurs connectés sont renvoyés vers la liste des événements.
 * (À placer après authGuard, qui s'occupe des visiteurs non connectés.)
 * L'API vérifie de toute façon le rôle à chaque scan : le guard sert le confort, pas la sécurité.
 */
export const scannerGuard: CanActivateFn = () => {
  if (inject(AuthService).isScanner()) {
    return true;
  }
  return inject(Router).createUrlTree(['/events']);
};
