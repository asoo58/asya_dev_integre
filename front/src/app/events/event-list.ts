import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { EventItem, EventService } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [DatePipe, DecimalPipe],
  template: `
    <h1>Événements à venir</h1>

    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    }

    @if (actionError()) {
      <p class="error" role="alert">{{ actionError() }}</p>
    }

    @if (events() === null) {
      <p>Chargement…</p>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} — {{ event.location }}</p>
            <p class="muted">
              Places restantes : {{ event.remainingSpots }} / {{ event.capacity }}
            </p>
            <p class="muted">
              Prix : {{ event.priceCents === 0 ? 'Gratuit' : (event.priceCents / 100 | number: '1.2-2') + ' EUR' }}
            </p>

            @if (event.myRegistrationId) {
              <p><strong>Inscrit</strong></p>
              <button type="button" [disabled]="busyEventId() === event.id" (click)="cancel(event)">
                Annuler
              </button>
            } @else if (event.remainingSpots <= 0) {
              <p><strong>Complet</strong></p>
            } @else {
              <button
                type="button"
                [disabled]="busyEventId() === event.id"
                (click)="register(event)"
              >
                S'inscrire
              </button>
            }
          </li>
        } @empty {
          <li>Aucun événement pour le moment.</li>
        }
      </ul>
    }
  `,
  styles: `
    .cards {
      list-style: none;
      padding: 0;
      display: grid;
      gap: 1rem;
    }
    .card {
      border: 1px solid #ddd;
      border-radius: 8px;
      padding: 1rem;
    }
    .muted {
      color: #555;
    }
    .error {
      color: #b00020;
    }
    button {
      margin-top: 0.5rem;
    }
  `,
})
export class EventList {
  private readonly eventService = inject(EventService);

  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly actionError = signal<string | null>(null);
  protected readonly busyEventId = signal<number | null>(null);

  constructor() {
    this.load();
  }

  private load(): void {
    this.eventService.list().subscribe({
      next: (events) => this.events.set(events),
      error: () =>
        this.error.set("Impossible de charger les événements. L'API est-elle démarrée ?"),
    });
  }

  protected register(event: EventItem): void {
    this.actionError.set(null);
    this.busyEventId.set(event.id);
    this.eventService.register(event.id).subscribe({
      next: () => {
        this.busyEventId.set(null);
        this.load();
      },
      error: (err) => {
        this.busyEventId.set(null);
        this.actionError.set(this.messageFromError(err));
      },
    });
  }

  protected cancel(event: EventItem): void {
    if (!event.myRegistrationId) {
      return;
    }

    this.actionError.set(null);
    this.busyEventId.set(event.id);
    this.eventService.cancel(event.myRegistrationId).subscribe({
      next: () => {
        this.busyEventId.set(null);
        this.load();
      },
      error: (err) => {
        this.busyEventId.set(null);
        this.actionError.set(this.messageFromError(err));
      },
    });
  }

  private messageFromError(err: unknown): string {
    if (err instanceof HttpErrorResponse) {
      const body = err.error;
      if (typeof body?.detail === 'string' && body.detail) return body.detail;
      if (typeof body?.message === 'string' && body.message) return body.message;
      if (typeof body?.['hydra:description'] === 'string' && body['hydra:description']) {
        return body['hydra:description'];
      }
    }

    return "L'action a échoué. Veuillez réessayer.";
  }
}
