import { Routes } from '@angular/router';
import { authGuard } from './core/auth.guard';
import { scannerGuard } from './core/scanner.guard';
import { EventList } from './events/event-list';
import { Login } from './login/login';

export const routes: Routes = [
  { path: 'login', component: Login, title: 'Connexion · EventFlow' },
  {
    path: 'events',
    component: EventList,
    canActivate: [authGuard],
    title: 'Événements · EventFlow',
  },
  {
    // Ticket 4A : contrôle des billets, chargé à la demande (la bibliothèque de scan ne pèse
    // que sur cette page). authGuard d'abord (connecté ?), puis scannerGuard (bon rôle ?).
    path: 'controle',
    loadComponent: () => import('./scan/control-page').then((m) => m.ControlPage),
    canActivate: [authGuard, scannerGuard],
    title: 'Contrôle · EventFlow',
  },
  { path: '', pathMatch: 'full', redirectTo: 'events' },
  { path: '**', redirectTo: 'events' },
];
