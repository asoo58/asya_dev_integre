import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

/** Forme d'un Event renvoyé par l'API (voir api/src/Entity/Event.php). */
export interface EventItem {
  id: number;
  title: string;
  description: string | null;
  startsAt: string;
  location: string;
  capacity: number;
  priceCents: number;
  remainingSpots: number;
  myRegistrationId: number | null;
  myRegistrationStatus: string | null;
}

export interface RegistrationResponse {
  id: number;
  status: string;
  checkoutUrl?: string | null;
}

export interface CheckoutRetryResponse {
  checkoutUrl: string;
}

/** Collection au format JSON-LD / Hydra renvoyée par API Platform. */
interface HydraCollection<T> {
  member: T[];
  totalItems: number;
}

@Injectable({ providedIn: 'root' })
export class EventService {
  private readonly http = inject(HttpClient);

  list(): Observable<EventItem[]> {
    return this.http
      .get<HydraCollection<EventItem>>('/api/events')
      .pipe(map((collection) => collection.member));
  }

  register(eventId: number): Observable<RegistrationResponse> {
    return this.http.post<RegistrationResponse>('/api/registrations', {
      event: `/api/events/${eventId}`,
    });
  }

  retryCheckout(registrationId: number): Observable<CheckoutRetryResponse> {
    return this.http.post<CheckoutRetryResponse>(
      `/api/registrations/${registrationId}/checkout`,
      {},
    );
  }

  cancelPending(registrationId: number): Observable<void> {
    return this.http.post<void>(`/api/registrations/${registrationId}/cancel-pending`, {});
  }

  cancel(registrationId: number): Observable<void> {
    return this.http.delete<void>(`/api/registrations/${registrationId}`);
  }

  downloadTicket(registrationId: number): Observable<Blob> {
    return this.http.get(`/api/registrations/${registrationId}/ticket`, {
      responseType: 'blob',
    });
  }
}
