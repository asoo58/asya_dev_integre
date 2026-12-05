import { Component, inject, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { EventService } from '../events/event.service';

@Component({
  selector: 'app-payment-cancel',
  imports: [RouterLink],
  template: `
    <h1>Paiement annulé</h1>
    <p>Le paiement n'a pas été finalisé. Aucun débit n'a été confirmé.</p>
    <p class="muted">La réservation en attente a été annulée. Vous pouvez réessayer.</p>
    @if (message()) {
      <p class="muted">{{ message() }}</p>
    }
    <a routerLink="/events">Retour aux événements</a>
  `,
  styles: `
    .muted {
      color: #555;
    }
  `,
})
export class PaymentCancel {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly eventService = inject(EventService);

  protected readonly message = signal<string | null>(null);

  constructor() {
    const idParam = this.route.snapshot.queryParamMap.get('registrationId');
    const registrationId = idParam ? Number(idParam) : null;
    if (!registrationId || Number.isNaN(registrationId)) {
      return;
    }

    this.eventService.cancelPending(registrationId).subscribe({
      next: () => {
        this.router.navigate(['/events'], { replaceUrl: true });
      },
      error: () => {
        this.message.set(
          "La réservation n'a pas pu être annulée automatiquement. Vous pouvez l'annuler depuis la liste des événements.",
        );
      },
    });
  }
}
