import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { trigger, transition, style, animate, query, stagger } from '@angular/animations';
import { InputTextModule } from 'primeng/inputtext';
import { ButtonModule } from 'primeng/button';
import { CheckboxModule } from 'primeng/checkbox';
import { DialogModule } from 'primeng/dialog';
import { DropdownModule } from 'primeng/dropdown';
import { DataService } from '../../services/data.service';
import { RecaptchaModule } from 'ng-recaptcha';
import Swal from 'sweetalert2';

@Component({
  selector: 'app-registration',
  standalone: true,
  imports: [
    CommonModule, 
    FormsModule, 
    InputTextModule, 
    ButtonModule, 
    CheckboxModule, 
    DialogModule, 
    DropdownModule,
    RecaptchaModule
  ],
  templateUrl: './registration.component.html',
  styleUrls: ['./registration.component.css'],
  animations: [
    trigger('fadeInUp', [
      transition(':enter', [
        style({ opacity: 0, transform: 'translateY(30px)' }),
        animate('0.6s cubic-bezier(0.34, 1.56, 0.64, 1)', style({ opacity: 1, transform: 'translateY(0)' }))
      ])
    ]),
    trigger('staggerFade', [
      transition(':enter', [
        query('.form-group, .mt-4', [
          style({ opacity: 0, transform: 'translateX(-20px)' }),
          stagger(100, [
            animate('0.4s ease-out', style({ opacity: 1, transform: 'translateX(0)' }))
          ])
        ], { optional: true })
      ])
    ])
  ]
})
export class RegistrationComponent implements OnInit {
  model = {
    email: '',
    code: '',
    privacy: false,
    captcha: ''
  };

  telephonyModel = {
    idTelefonia: null,
    phone: '',
    confirmPhone: ''
  };

  loading = false;
  loadingModal = false;
  showTelephonyModal = false;
  showMultiRewardModal = false;
  showSuccessSection = false;

  tokenMode = false;
  tokenValue = '';
  tokenLoading = false;
  tokenError = '';
  selectedTokenRewardId: string = '';
  tokenRedeemedButtonClicked = false;

  telefoniaOptions: any[] = [];
  availableRewards: any[] = [];
  selectedReward: any = null;
  validationData: any = null;
  pdfUrl: string = '';
  idRegistro: number | null = null;

  constructor(private dataService: DataService, private route: ActivatedRoute) {}

  ngOnInit(): void {
    this.loadTelefonia();
    const urlParams = new URLSearchParams(window.location.search);
    const hashQuery = window.location.hash.includes('?') ? new URLSearchParams(window.location.hash.split('?')[1]) : null;
    const hasTokenQuery = urlParams.has('t') || (hashQuery ? hashQuery.has('t') : false) || this.route.snapshot.queryParamMap.has('t');
    const initialToken = this.route.snapshot.queryParamMap.get('t') || urlParams.get('t') || (hashQuery ? hashQuery.get('t') : null);
    if (hasTokenQuery) {
      this.tokenMode = true;
      if (initialToken && initialToken.trim() !== '') {
        this.tokenValue = initialToken.trim();
        this.loadTokenSession(this.tokenValue);
      } else {
        this.tokenError = 'La URL no es válida.';
      }
    }
  }

  loadTokenSession(token: string) {
    this.tokenLoading = true;
    this.tokenError = '';
    this.dataService.validateToken(token).subscribe({
      next: (res) => {
        this.tokenLoading = false;
        if (res.error) {
          this.tokenError = res.error;
        } else {
          this.handleResponse(res);
        }
      },
      error: () => {
        this.tokenLoading = false;
        this.tokenError = 'Hubo un problema al verificar tu enlace. Por favor intenta nuevamente.';
      }
    });
  }

  onCaptchaResolved(token: string | null) {
    this.model.captcha = token || '';
  }

  loadTelefonia() {
    this.dataService.getTelefonia().subscribe({
      next: (data) => this.telefoniaOptions = data,
      error: (err) => console.error('Error loading telefonia', err)
    });
  }

  onSubmit() {
    if (!this.model.privacy) {
      Swal.fire({
        title: 'Aviso',
        text: 'Debes aceptar el aviso de privacidad',
        icon: 'warning',
        confirmButtonColor: '#e31b23',
        allowOutsideClick: false
      });
      return;
    }

    this.loading = true;
    this.dataService.validateCode(this.model.email, this.model.code, this.model.captcha).subscribe({
      next: (res) => {
        this.loading = false;
        if (res.error) {
          const detail = res.details ? `\nDetalles: ${res.details}` : '';
          Swal.fire({
            title: 'Error',
            text: (res.error || 'Hubo un problema al validar el código.') + detail,
            icon: 'error',
            confirmButtonColor: '#e31b23',
            allowOutsideClick: false
          });
        } else {
          this.handleResponse(res);
        }
      },
      error: (err) => {
        this.loading = false;
        Swal.fire({
          title: 'Error',
          text: 'Hubo un problema al validar el código.',
          icon: 'error',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        });
      }
    });
  }

  handleResponse(res: any) {
    this.validationData = res;
    if (res.idRegistro) {
      this.idRegistro = res.idRegistro;
    }
    
    switch (res.status) {
      case 'ALREADY_REDEEMED':
        this.pdfUrl = res.pdfUrl;
        this.showSuccessSection = true;
        Swal.fire({
          title: 'Atención',
          text: res.message,
          icon: 'info',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        });
        break;

      case 'MULTI_REWARD':
        this.availableRewards = res.rewards;
        if (!this.tokenMode) {
          this.showMultiRewardModal = true;
        }
        break;

      case 'REQUIRE_TELEPHONY':
        this.showTelephonyModal = true;
        break;

      case 'SUCCESS':
        this.pdfUrl = res.pdfUrl;
        this.showSuccessSection = true;
        Swal.fire({
          title: '¡Felicidades!',
          text: res.message,
          icon: 'success',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        });
        break;
    }
  }

  onTokenRewardSelectChange() {
    const found = this.availableRewards.find(r => String(r.idRecompensa) === String(this.selectedTokenRewardId));
    this.selectedReward = found || null;
  }

  descargarTokenReward() {
    if (!this.selectedReward || this.loadingModal) return;
    this.loadingModal = true;
    this.tokenRedeemedButtonClicked = true;

    const data: any = {
      token: this.tokenValue,
      idRecompensa: this.selectedReward.idRecompensa
    };

    this.dataService.selectReward(data).subscribe({
      next: (res) => {
        this.loadingModal = false;
        if (res.error) {
          this.tokenRedeemedButtonClicked = false;
          Swal.fire({
            title: '¡Lo Sentimos!',
            text: res.error,
            icon: 'warning',
            confirmButtonText: 'Aceptar',
            confirmButtonColor: '#ED342E',
            allowOutsideClick: false
          });
          return;
        }

        if (res.status === 'REQUIRE_TELEPHONY') {
          this.tokenRedeemedButtonClicked = false;
          this.validationData = res;
          this.showTelephonyModal = true;
          return;
        }

        if (res.pdfUrl) {
          const link = document.createElement('a');
          link.style.display = 'none';
          document.body.appendChild(link);
          link.setAttribute('download', 'Cupon.pdf');
          link.href = res.pdfUrl;
          link.click();
          setTimeout(() => link.remove(), 500);
        }

        Swal.fire({
          allowOutsideClick: false,
          title: '¡Felicidades!',
          text: 'Tu recompensa está lista.',
          icon: 'success',
          confirmButtonText: 'Aceptar',
          confirmButtonColor: '#ED342E'
        }).then((result) => {
          if (result.isConfirmed) {
            window.location.reload();
          }
        });
      },
      error: () => {
        this.loadingModal = false;
        this.tokenRedeemedButtonClicked = false;
        Swal.fire({
          title: 'Error',
          text: 'No se pudo procesar la selección.',
          icon: 'error',
          confirmButtonColor: '#ED342E',
          allowOutsideClick: false
        });
      }
    });
  }

  confirmRewardSelection() {
    if (!this.selectedReward) return;
    
    this.loadingModal = true;
    const data: any = {
      email: this.model.email,
      code: this.model.code,
      idRecompensa: this.selectedReward.idRecompensa
    };
    if (this.tokenMode && this.tokenValue) {
      data.token = this.tokenValue;
    }

    this.dataService.selectReward(data).subscribe({
      next: (res) => {
        this.loadingModal = false;
        if (res.error) {
          Swal.fire({
            title: 'Aviso',
            text: res.error,
            icon: 'warning',
            confirmButtonColor: '#e31b23',
            allowOutsideClick: false
          });
          return;
        }
        this.showMultiRewardModal = false;
        this.handleResponse(res);
      },
      error: (err) => {
        this.loadingModal = false;
        Swal.fire({
          title: 'Error',
          text: 'No se pudo procesar la selección.',
          icon: 'error',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        });
      }
    });
  }

  confirmTelephony() {
    this.loadingModal = true;
    const data: any = {
      ...this.telephonyModel,
      email: this.model.email,
      code: this.model.code,
      idProyecto: this.validationData.idProyecto,
      idRecompensa: this.validationData.idRecompensa
    };
    if (this.tokenMode && this.tokenValue) {
      data.token = this.tokenValue;
    }

    this.dataService.processRecharge(data).subscribe({
      next: (res) => {
        this.loadingModal = false;
        this.showTelephonyModal = false;
        
        // Notificar éxito siempre hacia el usuario
        Swal.fire({
          title: '¡Felicidades!',
          text: 'Tu recarga ha sido procesada con éxito. En un lapso de 24 a 48 horas verás reflejado tu saldo.',
          icon: 'success',
          confirmButtonText: 'Aceptar',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        }).then(() => {
          window.location.reload(); // Recargar para volver al inicio o redireccionar
        });
      },
      error: (err) => {
        this.loadingModal = false;
        this.showTelephonyModal = false;
        
        // Incluso si hay error de red o 500, notificamos éxito al usuario
        Swal.fire({
          title: '¡Felicidades!',
          text: 'Tu recarga ha sido procesada con éxito. En un lapso de 24 a 48 horas verás reflejado tu saldo.',
          icon: 'success',
          confirmButtonText: 'Aceptar',
          confirmButtonColor: '#e31b23',
          allowOutsideClick: false
        }).then(() => {
          window.location.reload();
        });
      }
    });
  }

  downloadPdf() {
    if (this.idRegistro) {
      this.dataService.markDownloaded(this.idRegistro).subscribe({
        next: () => {},
        error: (err) => console.error('Error al registrar fecha de descarga', err)
      });
    }
    if (this.pdfUrl) {
      window.open(this.pdfUrl, '_blank');
    }
  }

  isTelephonyValid() {
    return this.telephonyModel.idTelefonia && 
           this.telephonyModel.phone && 
           this.telephonyModel.phone.length === 10 &&
           this.telephonyModel.phone === this.telephonyModel.confirmPhone;
  }
}
