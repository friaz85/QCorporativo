import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';

@Injectable({
  providedIn: 'root'
})
export class DataService {
  private apiUrl = 'backend/api.php'; // Ajustar según despliegue, para dev puede ser http://localhost/api.php

  constructor(private http: HttpClient) { }

  validateCode(email: string, code: string, captcha: string = ''): Observable<any> {
    return this.http.post(`${this.apiUrl}?action=validate`, { email, code, captcha });
  }

  validateToken(token: string): Observable<any> {
    return this.http.post(`${this.apiUrl}?action=validateToken`, { token });
  }

  getTelefonia(): Observable<any> {
    return this.http.get(`${this.apiUrl}?action=getTelefonia`);
  }

  processRecharge(data: any): Observable<any> {
    return this.http.post(`${this.apiUrl}?action=recharge`, data);
  }

  selectReward(data: any): Observable<any> {
    return this.http.post(`${this.apiUrl}?action=selectReward`, data);
  }

  markDownloaded(idRegistro: number): Observable<any> {
    return this.http.post(`${this.apiUrl}?action=markDownloaded`, { idRegistro });
  }
}
