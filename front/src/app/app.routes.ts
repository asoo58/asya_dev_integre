import { Routes } from '@angular/router';
import { authGuard } from './core/auth.guard';
import { EventList } from './events/event-list';
import { Login } from './login/login';
import { PaymentCancel } from './payment/payment-cancel';
import { PaymentSuccess } from './payment/payment-success';

export const routes: Routes = [
  { path: 'login', component: Login, title: 'Connexion - EventFlow' },
  {
    path: 'events',
    component: EventList,
    canActivate: [authGuard],
    title: 'Événements - EventFlow',
  },
  {
    path: 'payment/success',
    component: PaymentSuccess,
    canActivate: [authGuard],
    title: 'Paiement reçu - EventFlow',
  },
  {
    path: 'payment/cancel',
    component: PaymentCancel,
    canActivate: [authGuard],
    title: 'Paiement annulé - EventFlow',
  },
  { path: '', pathMatch: 'full', redirectTo: 'events' },
  { path: '**', redirectTo: 'events' },
];
