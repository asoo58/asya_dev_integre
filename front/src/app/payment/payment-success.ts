import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

@Component({
  selector: 'app-payment-success',
  imports: [RouterLink],
  template: `
    <h1>Paiement reçu</h1>
    <p>Merci. Votre paiement a été pris en compte par Stripe.</p>
    <p class="muted">
      La confirmation de l'inscription est finalisée par le webhook Stripe. Si elle n'apparaît pas
      encore, rechargez la liste des événements dans quelques instants.
    </p>
    <a routerLink="/events">Retour aux événements</a>
  `,
  styles: `
    .muted {
      color: #555;
    }
  `,
})
export class PaymentSuccess {}
