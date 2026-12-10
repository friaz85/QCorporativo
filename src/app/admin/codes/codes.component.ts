import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import Swal from 'sweetalert2';

@Component({
  selector: 'app-codes',
  standalone: true,
  imports: [CommonModule, FormsModule],
  template: `
    <header class="topbar">
      <h1 class="topbar-title">Gestión de Códigos de Entrada</h1>
      <div class="topbar-breadcrumb">/ Gestión / <span>Códigos</span></div>
      <div class="topbar-right">
        <button class="btn btn-secondary" (click)="downloadLayout()">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
          </svg>
          Descargar Layout
        </button>
        <button class="btn btn-primary" (click)="openUploadModal()">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
          </svg>
          Carga Masiva
        </button>
      </div>
    </header>

    <div class="page-content">
      <div class="card">
        <div class="card-header">
          <div class="search-bar" style="width: 100%; justify-content: space-between;">
            <select class="form-control" style="width: auto; min-width: 200px;" [(ngModel)]="selectedProjectId" (change)="onProjectChange()">
              <option [value]="null">Filtrar por Proyecto...</option>
              <option *ngFor="let p of projects" [value]="p.idProyecto">{{ p.Proyecto }}</option>
            </select>

            <div class="search-input-wrapper">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
              </svg>
              <input type="text" class="form-control" [(ngModel)]="searchQuery" (input)="onSearch()" placeholder="Buscar código..." />
            </div>
          </div>
        </div>

        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Código</th>
                <th>Proyecto</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr *ngFor="let c of filteredCodes">
                <td>{{ c.idCodigoEntrada }}</td>
                <td class="font-bold" style="color: var(--3m-red);">{{ c.CodigoEntrada }}</td>
                <td>{{ getProjectName(c.idProyecto) }}</td>
                <td>
                  <span class="badge" [class.badge-approved]="c.Activo == 1" [class.badge-rejected]="c.Activo != 1">
                    {{ c.Activo == 1 ? 'Disponible' : 'Utilizado' }}
                  </span>
                </td>
              </tr>
              <tr *ngIf="loading">
                <td colspan="4" style="text-align: center; color: var(--gray-400); padding: 30px;">
                  <span class="spinner-sm" style="margin-right: 8px;"></span> Cargando códigos...
                </td>
              </tr>
              <tr *ngIf="!loading && !filteredCodes.length">
                <td colspan="4" style="text-align: center; color: var(--gray-400); padding: 30px;">
                  No se encontraron códigos registrados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ UPLOAD MODAL ══ -->
    <div class="modal-overlay" *ngIf="showUploadDialog" (click)="showUploadDialog = false">
      <div class="modal" style="width: min(580px, 96vw);" (click)="$event.stopPropagation()">
        <div class="modal-header">
          <span class="modal-title">Carga Masiva de Códigos</span>
          <button class="modal-close" (click)="showUploadDialog = false">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        <div class="modal-body" style="padding: 22px;">
          <div class="form-group">
            <label class="form-label" style="margin-bottom: 10px;">Tipo de Carga</label>
            <div style="display: flex; gap: 20px;">
              <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600;">
                <input type="radio" name="uploadType" [(ngModel)]="uploadType" value="entrada" />
                Códigos de Entrada
              </label>
              <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600;">
                <input type="radio" name="uploadType" [(ngModel)]="uploadType" value="salida" />
                Códigos de Salida
              </label>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Asociar al Proyecto <span class="required">*</span></label>
            <select class="form-control" [(ngModel)]="uploadProjectId" (change)="onUploadProjectChange()">
              <option [ngValue]="null">— Selecciona un Proyecto —</option>
              <option *ngFor="let p of projects" [value]="p.idProyecto">
                [ID {{ p.idProyecto }}] {{ p.Proyecto }} ({{ p.multiRecompensa == 1 ? 'Multirecompensa' : 'Individual' }})
              </option>
            </select>
          </div>

          <div class="form-group" *ngIf="uploadType === 'salida' || !isUploadProjectMulti()">
            <label class="form-label">Recompensa {{ uploadType === 'salida' ? '*' : '(Opcional — se toma la del proyecto)' }}</label>
            <select class="form-control" [(ngModel)]="uploadRewardId">
              <option [ngValue]="null">— Automática del Proyecto —</option>
              <option *ngFor="let r of rewards" [value]="r.idRecompensa">[ID {{ r.idRecompensa }}] {{ r.Nombre }}</option>
            </select>
          </div>

          <div style="background:#f0f9ff; border:1px solid #bae6fd; border-radius:10px; padding:14px; margin-bottom:16px;">
            <label style="font-size:12px; font-weight:700; color:#0369a1; text-transform:uppercase; display:block; margin-bottom:8px;">
              📄 Opción 1: Cargar archivo CSV
            </label>
            <input type="file" accept=".csv,.txt" (change)="onFileSelected($event)" class="form-control" style="padding:6px; font-size:13px;" />
            <small style="color:#0369a1; font-size:11px; display:block; margin-top:4px;">
              Puede ser una sola columna con puros códigos (1 por fila), o el layout completo (<code>Codigo,idProyecto,idRecompensa</code>).
            </small>
          </div>

          <div class="form-group" *ngIf="uploadType === 'entrada'" style="margin-bottom: 6px;">
            <label class="form-label">✍️ Opción 2: Pegar Códigos de Entrada directamente (1 por línea)</label>
            <textarea class="form-control" rows="5" [(ngModel)]="pastedCodesText" placeholder="CODIGO0001&#10;CODIGO0002&#10;CODIGO0003"></textarea>
            <small style="color:var(--gray-500); font-size:11.5px;">{{ countPastedCodes() }} códigos detectados</small>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" (click)="showUploadDialog = false">Cancelar</button>
          <button class="btn btn-primary" [disabled]="uploading || (!selectedFile && !countPastedCodes())" (click)="submitCodes()">
            {{ uploading ? 'Cargando...' : 'Cargar Códigos' }}
          </button>
        </div>
      </div>
    </div>
  `
})
export class CodesComponent implements OnInit {
  codes: any[] = [];
  filteredCodes: any[] = [];
  projects: any[] = [];
  rewards: any[] = [];
  selectedProjectId: any = null;
  searchQuery: string = '';
  loading: boolean = false;
  showUploadDialog: boolean = false;
  uploadType: string = 'entrada';
  uploadProjectId: any = null;
  uploadRewardId: any = null;
  pastedCodesText: string = '';

  selectedFile: File | null = null;
  uploading: boolean = false;

  constructor(private http: HttpClient) {}

  ngOnInit() {
    this.loadProjects();
    this.loadRewards();
    this.loadCodes();
  }

  loadProjects() {
    this.http.get<any[]>('backend/admin_api.php?action=get_projects').subscribe(data => {
      this.projects = Array.isArray(data) ? data : [];
    });
  }

  loadRewards() {
    this.http.get<any[]>('backend/admin_api.php?action=get_rewards').subscribe(data => {
      this.rewards = Array.isArray(data) ? data : [];
    });
  }

  loadCodes() {
    this.loading = true;
    const projParam = (this.selectedProjectId && this.selectedProjectId !== 'null') ? `&idProyecto=${this.selectedProjectId}` : '';
    this.http.get<any[]>(`backend/admin_api.php?action=get_codes${projParam}`).subscribe({
      next: data => {
        this.codes = Array.isArray(data) ? data : [];
        this.applyFilters();
        this.loading = false;
      },
      error: () => {
        this.loading = false;
      }
    });
  }

  onProjectChange() {
    this.loadCodes();
  }

  onSearch() {
    this.applyFilters();
  }

  applyFilters() {
    this.filteredCodes = this.codes.filter(c => {
      const matchProject = !this.selectedProjectId || this.selectedProjectId === 'null' || c.idProyecto == this.selectedProjectId;
      const matchQuery = !this.searchQuery || c.CodigoEntrada.toLowerCase().includes(this.searchQuery.toLowerCase());
      return matchProject && matchQuery;
    });
  }

  downloadLayout() {
    window.open(`backend/admin_api.php?action=download_layout&type=${this.uploadType}`, '_blank');
  }

  openUploadModal() {
    this.selectedFile = null;
    this.pastedCodesText = '';
    this.uploadType = 'entrada';
    this.uploadProjectId = (this.selectedProjectId && this.selectedProjectId !== 'null') ? this.selectedProjectId : null;
    this.onUploadProjectChange();
    this.showUploadDialog = true;
  }

  onUploadProjectChange() {
    const proj = this.projects.find(p => p.idProyecto == this.uploadProjectId);
    this.uploadRewardId = proj && proj.idRecompensa ? proj.idRecompensa : null;
  }

  isUploadProjectMulti(): boolean {
    const proj = this.projects.find(p => p.idProyecto == this.uploadProjectId);
    return !!(proj && proj.multiRecompensa == 1);
  }

  countPastedCodes(): number {
    if (!this.pastedCodesText) return 0;
    return this.pastedCodesText
      .split(/\r?\n/)
      .map(l => l.trim())
      .filter(l => l.length > 0).length;
  }

  onFileSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files.length) {
      this.selectedFile = input.files[0];
    }
  }

  submitCodes() {
    if (this.selectedFile) {
      this.uploadFile();
      return;
    }

    if (this.uploadType === 'entrada' && this.countPastedCodes() > 0) {
      if (!this.uploadProjectId || this.uploadProjectId === 'null') {
        Swal.fire('Proyecto requerido', 'Por favor selecciona el proyecto al que pertenecen los códigos.', 'warning');
        return;
      }
      const codes = this.pastedCodesText
        .split(/\r?\n/)
        .map(l => l.split(/[,;\t]/)[0].trim())
        .filter(l => l.length > 0);

      this.uploading = true;
      const payload = {
        idProyecto: Number(this.uploadProjectId),
        idRecompensa: this.uploadRewardId ? Number(this.uploadRewardId) : 0,
        codes
      };

      this.http.post<any>('backend/admin_api.php?action=add_entry_codes', payload).subscribe({
        next: (res) => {
          this.uploading = false;
          if (res && res.error) {
            Swal.fire('Error', res.error, 'error');
            return;
          }
          this.showUploadDialog = false;
          this.pastedCodesText = '';
          this.selectedProjectId = payload.idProyecto;
          Swal.fire({
            title: 'Carga Completada',
            text: `Se importaron ${res.imported} códigos de entrada. Duplicados/Omitidos: ${res.errors}`,
            icon: 'success'
          });
          this.loadCodes();
        },
        error: () => {
          this.uploading = false;
          Swal.fire('Error', 'No se pudieron guardar los códigos de entrada.', 'error');
        }
      });
    }
  }

  uploadFile() {
    if (!this.selectedFile) return;
    if (this.uploadType === 'salida' && (!this.uploadProjectId || !this.uploadRewardId)) {
      Swal.fire('Datos requeridos', 'Selecciona Proyecto y Recompensa para los códigos de salida (o cárgalos desde Recompensas → Códigos).', 'warning');
      return;
    }

    this.uploading = true;
    const formData = new FormData();
    formData.append('file', this.selectedFile);
    if (this.uploadProjectId && this.uploadProjectId !== 'null') {
      formData.append('idProyecto', String(this.uploadProjectId));
    }
    if (this.uploadRewardId && this.uploadRewardId !== 'null') {
      formData.append('idRecompensa', String(this.uploadRewardId));
    }

    this.http.post(`backend/admin_api.php?action=upload_codes&type=${this.uploadType}`, formData).subscribe({
      next: (res: any) => {
        this.uploading = false;
        if (res && res.error) {
          Swal.fire('Error', res.error, 'error');
          return;
        }
        this.showUploadDialog = false;
        this.selectedFile = null;
        if (this.uploadProjectId && this.uploadProjectId !== 'null') {
          this.selectedProjectId = this.uploadProjectId;
        }
        Swal.fire({
          title: 'Carga Completada',
          text: `Se importaron ${res.imported} registros. Errores/Duplicados: ${res.errors}`,
          icon: res.imported > 0 ? 'success' : 'warning'
        });
        this.loadCodes();
      },
      error: () => {
        this.uploading = false;
        Swal.fire('Error', 'No se pudo subir el archivo.', 'error');
      }
    });
  }

  getProjectName(id: number) {
    return this.projects.find(p => p.idProyecto == id)?.Proyecto || 'Desconocido';
  }
}