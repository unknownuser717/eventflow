import { DatePipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { EventItem, EventService } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [DatePipe],
  template: `
    <h1>Événements à venir</h1>

    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    } @else if (events() === null) {
      <p>Chargement…</p>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</p>
            <p class="muted">Jauge : {{ event.capacity }} places</p>
            <!-- Ticket 1 : bouton « S'inscrire » + places restantes -->
          </li>
        } @empty {
          <li>Aucun événement pour le moment.</li>
        }
      </ul>
    }
  `,
})
export class EventList {
  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly error = signal<string | null>(null);

  constructor() {
    inject(EventService)
      .list()
      .subscribe({
        next: (events) => this.events.set(events),
        error: () =>
          this.error.set("Impossible de charger les événements. L'API est-elle démarrée ?"),
      });
  }
}
