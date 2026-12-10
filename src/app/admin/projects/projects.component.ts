import { Component, OnInit, ViewChild, ElementRef } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import Swal from 'sweetalert2';

@Component({
  selector: 'app-projects',
  standalone: true,
  imports: [CommonModule, FormsModule],
  template: `
    <header class="topbar">
      <h1 class="topbar-title">Proyectos</h1>
      <div class="topbar-breadcrumb">/ Gestión / <span>Proyectos</span></div>
      <div class="topbar-right">
        <button class="btn btn-primary" (click)="openNew()">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
          </svg>
          Nuevo Proyecto
        </button>
      </div>
    </header>

    <div class="page-content">
      <div class="card">
        <div class="card-header">
          <div class="search-bar" style="width: 100%; justify-content: flex-end;">
            <div class="search-input-wrapper">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
              </svg>
              <input type="text" class="form-control" [(ngModel)]="searchQuery" (input)="onSearch()" placeholder="Buscar proyecto..." />
            </div>
          </div>
        </div>

        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Tipo</th>
                <th>PDF Template</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <tr *ngFor="let p of filteredProjects">
                <td>{{ p.idProyecto }}</td>
                <td class="font-bold">{{ p.Proyecto }}</td>
                <td>
                  <span class="badge" [style.background]="p.multiRecompensa == 1 ? '#e3f2fd' : '#f1f5f9'" [style.color]="p.multiRecompensa == 1 ? '#0d47a1' : '#475569'">
                    {{ p.multiRecompensa == 1 ? 'Multi' : (p.multiRecompensa == 2 ? 'Directo' : 'Individual') }}
                  </span>
                </td>
                <td>{{ p.nombrePdf || 'Ninguno' }}</td>
                <td>
                  <div style="display:flex; gap:6px;">
                    <button class="btn btn-secondary btn-sm" (click)="editProject(p)">✏️ Editar</button>
                    <button class="btn btn-danger btn-sm" (click)="deleteProject(p)">
                      <svg width="14" height="14" fill="none" stroke="#fff" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                      </svg>
                    </button>
                  </div>
                </td>
              </tr>
              <tr *ngIf="!filteredProjects.length">
                <td colspan="5" style="text-align: center; color: var(--gray-400); padding: 30px;">
                  No hay proyectos registrados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ PROJECT EDITOR MODAL ══ -->
    <div class="modal-overlay" *ngIf="projectDialog" (click)="hideDialog()">
      <div class="modal" style="width:min(750px,96vw); max-height:85vh; overflow-y:auto;" (click)="$event.stopPropagation()">
        <div class="modal-header">
          <span class="modal-title">Detalles del Proyecto</span>
          <button class="modal-close" (click)="hideDialog()">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        <div class="modal-body" style="padding: 22px;">
          <!-- Custom Premium Tabs -->
          <div style="display:flex; gap:10px; border-bottom:1px solid var(--gray-200); padding-bottom:12px; margin-bottom:20px; flex-wrap:wrap;">
            <button class="filter-tab" [class.active]="activeTab === 'general'" (click)="activeTab = 'general'">General</button>
            <button class="filter-tab" [class.active]="activeTab === 'coords'" (click)="activeTab = 'coords'" *ngIf="project.multiRecompensa != 1">Coordenadas PDF</button>
            <button class="filter-tab" [class.active]="activeTab === 'montos'" (click)="activeTab = 'montos'" *ngIf="project.multiRecompensa != 1">Montos</button>
            <button class="filter-tab" [class.active]="activeTab === 'rewards'" (click)="activeTab = 'rewards'" *ngIf="project.multiRecompensa == 1">
              🎁 Configurar Recompensas y PDFs ({{ associatedRewards.length }})
            </button>
          </div>

          <!-- TAB: GENERAL -->
          <div *ngIf="activeTab === 'general'">
            <div class="form-group">
              <label class="form-label">Nombre del Proyecto <span class="required">*</span></label>
              <input type="text" class="form-control" [(ngModel)]="project.Proyecto" placeholder="Ej. Campaña Navidad" />
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Tipo de Recompensa</label>
                <select class="form-control" [(ngModel)]="project.multiRecompensa" (change)="onTypeChange()">
                  <option [value]="0">Individual</option>
                  <option [value]="1">Multirecompensa (El usuario elige)</option>
                  <option [value]="2">Directo (Viene asignada en código)</option>
                </select>
              </div>
              <div class="form-group" style="display:flex; align-items:center; gap:8px; padding-top:24px;">
                <input type="checkbox" id="pact" [checked]="project.Activo == 1" (change)="project.Activo = $any($event.target).checked ? 1 : 0" />
                <label for="pact" style="font-weight:600; cursor:pointer;">Proyecto Activo</label>
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Cliente</label>
                <select class="form-control" [(ngModel)]="project.idCliente">
                  <option [ngValue]="null">— Sin cliente —</option>
                  <option *ngFor="let c of allClients" [value]="c.idCliente">{{ c.Cliente }}</option>
                </select>
              </div>
              <div class="form-group" *ngIf="project.multiRecompensa != 1">
                <label class="form-label">Recompensa Principal</label>
                <select class="form-control" [(ngModel)]="project.idRecompensa">
                  <option [ngValue]="null">— Seleccionar recompensa —</option>
                  <option *ngFor="let r of allRewards" [value]="r.idRecompensa">{{ r.Nombre }}</option>
                </select>
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Fecha de Inicio</label>
                <input type="date" class="form-control" [(ngModel)]="project.FechaInicio" />
              </div>
              <div class="form-group">
                <label class="form-label">Fecha de Fin</label>
                <input type="date" class="form-control" [(ngModel)]="project.FechaFin" />
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Participaciones Máx por Correo</label>
                <input type="number" class="form-control" [(ngModel)]="project.numeroParticipaciones" min="1" />
              </div>
              <div class="form-group" *ngIf="project.multiRecompensa != 1">
                <label class="form-label">Cantidad de Códigos a Imprimir</label>
                <input type="number" class="form-control" [(ngModel)]="project.numeroCodigos" min="1" max="4" />
              </div>
            </div>

            <div style="background:#f8fafc; border:1px solid var(--gray-200); border-radius:10px; padding:12px 14px; margin-top:4px;">
              <div style="display:flex; align-items:center; gap:8px;">
                <input type="checkbox" id="useWaUrl" [checked]="useExternalUrl" (change)="toggleExternalUrl($any($event.target).checked)" />
                <label for="useWaUrl" style="font-weight:600; cursor:pointer; margin:0; font-size:13px;">
                  📲 Canje vía WhatsApp con Link Externo (<code>urlExterna</code>)
                </label>
              </div>
              <small style="display:block; color:var(--gray-500); font-size:11px; margin-top:4px;">
                Actívalo solo cuando el proyecto se valide por WhatsApp y deba enviar un enlace web (Multirecompensa o Recarga TA). Déjalo desactivado para proyectos solo Web o de PDF directo en WhatsApp.
              </small>
              <div class="form-group" *ngIf="useExternalUrl" style="margin-top:10px; margin-bottom:0;">
                <label class="form-label" style="font-size:11.5px;">URL Externa</label>
                <input type="text" class="form-control" [(ngModel)]="project.urlExterna" placeholder="https://qrewards.com.mx/corporativo/?t=" />
              </div>
            </div>

            <div *ngIf="project.multiRecompensa == 1" style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:12px 14px; margin-top:12px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
              <span style="font-size:12px; color:#1e40af; line-height:1.4;">
                💡 <strong>Proyecto Multirecompensa:</strong> cada recompensa lleva su propia plantilla PDF, coordenadas, QR o monto en la pestaña de recompensas.
              </span>
              <button type="button" class="btn btn-primary btn-sm" style="white-space:nowrap;" (click)="activeTab = 'rewards'">
                Configurar Recompensas y PDFs →
              </button>
            </div>
          </div>

          <!-- TAB: COORDENADAS PDF -->
          <div *ngIf="activeTab === 'coords'">
            <div style="display:grid; grid-template-columns:2fr 1fr; gap:12px;">
              <div class="form-group">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                  <label class="form-label" style="margin:0;">Plantilla PDF (.pdf)</label>
                  <label class="btn btn-secondary btn-sm" style="cursor:pointer; margin:0; padding:3px 10px; font-size:11.5px;">
                    {{ uploadingPdf ? '⏳ Subiendo...' : '📤 Subir nuevo PDF' }}
                    <input type="file" accept=".pdf,application/pdf" style="display:none;" [disabled]="uploadingPdf" (change)="onPdfFileUpload($event, project)" />
                  </label>
                </div>
                <select class="form-control" [(ngModel)]="project.nombrePdf">
                  <option value="">— Seleccionar plantilla —</option>
                  <option *ngFor="let pdf of availablePdfs" [value]="pdf">{{ pdf }}</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Número de Páginas</label>
                <input type="number" class="form-control" [(ngModel)]="project.numeroPaginas" min="1" />
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Tamaño de Fuente Texto</label>
                <input type="number" class="form-control" [(ngModel)]="project.fuenteTexto" placeholder="12" />
              </div>
              <div class="form-group">
                <label class="form-label">Color de Texto (Hex)</label>
                <input type="text" class="form-control" [(ngModel)]="project.colorTexto" placeholder="#000000" />
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; background:#f8fafc; padding:12px; border-radius:8px; border:1px solid var(--gray-200);">
              <div class="form-group" style="display:flex; align-items:center; gap:8px; margin:0;">
                <input type="checkbox" id="esQrCheck" [checked]="project.esQr == 1" (change)="project.esQr = $any($event.target).checked ? 1 : 0" />
                <label for="esQrCheck" style="font-weight:600; cursor:pointer; margin:0; font-size:13px;">📱 Imprimir Código 1 como QR</label>
              </div>
              <div class="form-group" style="margin:0;" *ngIf="project.esQr == 1">
                <label class="form-label" style="font-size:11px;">Tamaño QR (mm)</label>
                <input type="number" class="form-control" [(ngModel)]="project.tamanoQr" placeholder="35" min="10" max="200" />
              </div>
            </div>

            <!-- Coordenadas dedicadas para QR en el Proyecto -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; background:#eff6ff; padding:10px 12px; border-radius:8px; border:1px dashed #93c5fd;" *ngIf="project.esQr == 1">
              <div class="form-group" style="margin:0;">
                <label class="form-label" style="font-size:11px; color:#1d4ed8; font-weight:600;">Eje X QR (mm)</label>
                <input type="number" class="form-control" [(ngModel)]="project.ejeXQr" placeholder="151" />
              </div>
              <div class="form-group" style="margin:0;">
                <label class="form-label" style="font-size:11px; color:#1d4ed8; font-weight:600;">Eje Y QR (mm)</label>
                <input type="number" class="form-control" [(ngModel)]="project.ejeYQr" placeholder="197" />
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:10px; padding:16px; margin-bottom:16px;">
              <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--gray-200); padding-bottom:8px; margin-bottom:12px; gap:8px; flex-wrap:wrap;">
                <h4 style="margin:0;">Coordenadas de Códigos (Ejes)</h4>
                <div style="display:flex; gap:8px;">
                  <button class="btn btn-secondary btn-sm" [disabled]="testingPdf" (click)="testPdfPrint(project)" title="Genera el PDF real con FPDF usando estas coordenadas sin quemar inventario">
                    {{ testingPdf ? '⏳ Generando...' : '🖨️ Probar Impresión PDF' }}
                  </button>
                  <button class="btn btn-secondary btn-sm" (click)="openVisualEditor()">📍 Diseñador Visual de PDF</button>
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:8px;">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje X1</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeX" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje Y1</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeY" />
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:8px;" *ngIf="project.numeroCodigos >= 2 || project.multiRecompensa == 1">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje X2</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeX2" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje Y2</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeY2" />
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:8px;" *ngIf="project.numeroCodigos >= 3 || project.multiRecompensa == 1">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje X3</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeX3" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje Y3</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeY3" />
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:8px;" *ngIf="project.numeroCodigos >= 4 || project.multiRecompensa == 1">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje X4</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeX4" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje Y4</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeY4" />
                </div>
              </div>
            </div>
          </div>

          <!-- TAB: MONTOS -->
          <div *ngIf="activeTab === 'montos'">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
              <div class="form-group">
                <label class="form-label">Monto Recarga / Por Defecto</label>
                <input type="text" class="form-control" [(ngModel)]="project.MontoRecarga" placeholder="100.00" />
              </div>
              <div class="form-group" style="display:flex; align-items:center; gap:8px; padding-top:24px;">
                <input type="checkbox" id="mva" [checked]="project.montoVariable == 1" (change)="project.montoVariable = $any($event.target).checked ? '1' : '0'" />
                <label for="mva" style="font-weight:600; cursor:pointer;">Imprimir Monto en PDF</label>
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:10px; padding:16px;" *ngIf="project.montoVariable == 1">
              <h4 style="margin:0; border-bottom:1px solid var(--gray-200); padding-bottom:8px; margin-bottom:12px;">Configuración del Monto Impreso</h4>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje X (Monto)</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeXMonto" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Eje Y (Monto)</label>
                  <input type="number" class="form-control" [(ngModel)]="project.ejeYMonto" />
                </div>
              </div>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Fuente Monto</label>
                  <input type="number" class="form-control" [(ngModel)]="project.fuenteTextoMonto" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:11px;">Color Monto (Hex)</label>
                  <input type="text" class="form-control" [(ngModel)]="project.colorTextoMonto" placeholder="#000000" />
                </div>
              </div>
            </div>
          </div>

          <!-- TAB: RECOMPENSAS ASOCIADAS -->
          <div *ngIf="activeTab === 'rewards' && project.multiRecompensa == 1">
            <div style="border:1px solid var(--gray-200); border-radius:10px; padding:16px; margin-bottom:20px; background:#f9fafb;">
              <h4 style="margin:0; margin-bottom:12px;">Asociar Nueva Recompensa</h4>
              <div style="display:flex; gap:10px;">
                <select class="form-control" style="flex:1;" [(ngModel)]="selectedRewardToAdd">
                  <option [value]="null">Selecciona una Recompensa...</option>
                  <option *ngFor="let rew of availableRewardsOptions" [ngValue]="rew">{{ rew.Nombre }}</option>
                </select>
                <button class="btn btn-primary" (click)="addRewardRelation()">Agregar</button>
              </div>
            </div>

            <h4 style="margin-bottom:12px;">Configuración por Recompensa Asociada</h4>
            <div style="display:flex; flex-direction:column; gap:14px; max-height:22rem; overflow-y:auto; padding-right:6px;">
              <div *ngFor="let rel of associatedRewards; let i = index" style="border:1px solid var(--gray-200); border-radius:10px; padding:16px; background:white; position:relative; box-shadow:var(--shadow);">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--gray-200); padding-bottom:8px; margin-bottom:12px; gap:8px; flex-wrap:wrap;">
                  <h4 style="margin:0; color:var(--3m-red);">{{ rel.Nombre }}</h4>
                  <div style="display:flex; align-items:center; gap:8px;">
                    <button class="btn btn-secondary btn-sm" [disabled]="testingPdf" (click)="testPdfPrint(rel)" title="Genera el PDF real con FPDF usando estas coordenadas sin quemar inventario">
                      {{ testingPdf ? '⏳ Generando...' : '🖨️ Probar Impresión' }}
                    </button>
                    <button class="btn btn-secondary btn-sm" (click)="openVisualEditor(rel, i)">📍 Diseño Visual de PDF</button>
                    <button class="btn btn-danger btn-sm" style="padding:4px 8px;" title="Quitar recompensa" (click)="removeRewardRelation(i)">✕</button>
                  </div>
                </div>

                <div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:12px; margin-bottom:12px;">
                  <div class="form-group" style="margin:0;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                      <label class="form-label" style="font-size:11px; margin:0;">Plantilla PDF</label>
                      <label class="btn btn-secondary btn-sm" style="cursor:pointer; margin:0; padding:2px 8px; font-size:11px;">
                        {{ uploadingPdf ? '⏳ Subiendo...' : '📤 Subir PDF' }}
                        <input type="file" accept=".pdf,application/pdf" style="display:none;" [disabled]="uploadingPdf" (change)="onPdfFileUpload($event, rel)" />
                      </label>
                    </div>
                    <select class="form-control" [(ngModel)]="rel.nombrePdf">
                      <option value="">— Seleccionar —</option>
                      <option *ngFor="let pdf of availablePdfs" [value]="pdf">{{ pdf }}</option>
                    </select>
                  </div>
                  <div class="form-group" style="margin:0;">
                    <label class="form-label" style="font-size:11px;">Páginas</label>
                    <input type="number" class="form-control" [(ngModel)]="rel.numeroPaginas" />
                  </div>
                  <div class="form-group" style="margin:0;">
                    <label class="form-label" style="font-size:11px;">Límite Códigos</label>
                    <input type="number" class="form-control" [(ngModel)]="rel.numeroCodigos" />
                  </div>
                </div>

                <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; margin-bottom:12px;">
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje X1</label><input type="number" class="form-control" [(ngModel)]="rel.ejeX" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje Y1</label><input type="number" class="form-control" [(ngModel)]="rel.ejeY" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje X2</label><input type="number" class="form-control" [(ngModel)]="rel.ejeX2" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje Y2</label><input type="number" class="form-control" [(ngModel)]="rel.ejeY2" /></div>
                </div>

                <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; margin-bottom:12px;">
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje X3</label><input type="number" class="form-control" [(ngModel)]="rel.ejeX3" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje Y3</label><input type="number" class="form-control" [(ngModel)]="rel.ejeY3" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje X4</label><input type="number" class="form-control" [(ngModel)]="rel.ejeX4" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Eje Y4</label><input type="number" class="form-control" [(ngModel)]="rel.ejeY4" /></div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px; margin-bottom:12px;">
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:11px;">Tamaño Fuente (pt)</label><input type="number" class="form-control" [(ngModel)]="rel.fuenteTexto" placeholder="12" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:11px;">Color Texto (Hex)</label><input type="text" class="form-control" [(ngModel)]="rel.colorTexto" placeholder="#000000" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:11px;">Monto Recarga</label><input type="text" class="form-control" [(ngModel)]="rel.MontoRecarga" /></div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;" *ngIf="rel.montoVariable == 1">
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:11px;">Eje X Monto</label><input type="number" class="form-control" [(ngModel)]="rel.ejeXMonto" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:11px;">Eje Y Monto</label><input type="number" class="form-control" [(ngModel)]="rel.ejeYMonto" /></div>
                </div>

                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; background:#f8fafc; padding:8px 12px; border-radius:6px; border:1px solid var(--gray-200);">
                  <div style="display:flex; align-items:center; gap:8px;">
                    <input type="checkbox" id="esQrRel-{{i}}" [checked]="rel.esQr == 1" (change)="rel.esQr = $any($event.target).checked ? 1 : 0" />
                    <label for="esQrRel-{{i}}" style="font-weight:600; cursor:pointer; font-size:12px; margin:0;">📱 Imprimir Código 1 como QR</label>
                  </div>
                  <div *ngIf="rel.esQr == 1" style="display:flex; align-items:center; gap:6px;">
                    <label style="font-size:11px; margin:0;">Tamaño QR (mm):</label>
                    <input type="number" class="form-control" style="width:70px; padding:4px 8px;" [(ngModel)]="rel.tamanoQr" placeholder="35" />
                  </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px; background:#eff6ff; padding:8px 12px; border-radius:6px; border:1px dashed #93c5fd;" *ngIf="rel.esQr == 1">
                  <div class="form-group" style="margin:0;">
                    <label class="form-label" style="font-size:11px; color:#1d4ed8; font-weight:600;">Eje X QR (mm)</label>
                    <input type="number" class="form-control" [(ngModel)]="rel.ejeXQr" placeholder="151" />
                  </div>
                  <div class="form-group" style="margin:0;">
                    <label class="form-label" style="font-size:11px; color:#1d4ed8; font-weight:600;">Eje Y QR (mm)</label>
                    <input type="number" class="form-control" [(ngModel)]="rel.ejeYQr" placeholder="197" />
                  </div>
                </div>

                <div style="display:flex; align-items:center; gap:8px;">
                  <input type="checkbox" id="mva-{{i}}" [checked]="rel.montoVariable == 1" (change)="rel.montoVariable = $any($event.target).checked ? 1 : 0" />
                  <label for="mva-{{i}}" style="font-weight:600; cursor:pointer;">Imprimir Monto</label>
                </div>
              </div>

              <div *ngIf="associatedRewards.length === 0" style="text-align:center; padding:30px; color:var(--gray-400);">
                No hay recompensas asociadas a este proyecto todavía.
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" (click)="hideDialog()">Cancelar</button>
          <button class="btn btn-primary" (click)="saveProject()">Guardar Proyecto</button>
        </div>
      </div>
    </div>

    <!-- ══ VISUAL PDF EDITOR MODAL ══ -->
    <div class="modal-overlay" *ngIf="visualEditorDialog" (click)="visualEditorDialog = false">
      <div class="modal" style="width:min(1100px, 98vw); height:90vh; display:grid; grid-template-rows: auto 1fr auto;" (click)="$event.stopPropagation()">
        <div class="modal-header">
          <span class="modal-title">📍 Diseñador Visual de PDF - {{ visualEditorTitle }}</span>
          <button class="modal-close" (click)="visualEditorDialog = false">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        
        <div class="editor-columns">
          <!-- Left settings panel -->
          <div class="editor-left">
            <h4 style="margin-bottom:12px;">Posicionamiento</h4>
            <p style="font-size:11.5px; color:var(--gray-600); margin-bottom:16px;">Arrastra las cajas en el PDF a la derecha o escribe sus posiciones en milímetros (mm).</p>

            <div class="form-group">
              <label class="form-label">Plantilla PDF</label>
              <input type="text" class="form-control" [(ngModel)]="visualTarget.nombrePdf" readonly />
            </div>

            <!-- Fuente y Color -->
            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px; margin-bottom:12px; background:#f9fafb;">
              <span style="font-weight:700; font-size:11.5px; display:block; margin-bottom:8px;">Tipografía</span>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:10px;">Tamaño Fuente (pt)</label>
                  <input type="number" class="form-control" [(ngModel)]="visualTarget.fuenteTexto" (ngModelChange)="syncVisualBoxes()" min="6" max="72" placeholder="12" />
                </div>
                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="font-size:10px;">Color Texto</label>
                  <input type="text" class="form-control" [(ngModel)]="visualTarget.colorTexto" placeholder="#000000" />
                </div>
              </div>
            </div>

            <!-- Ejes inputs -->
            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px; margin-bottom:12px;">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                <span style="font-weight:700; color:var(--3m-red); font-size:11.5px;">Código 1</span>
                <div style="display:flex; align-items:center; gap:6px;">
                  <input type="checkbox" id="vEsQr" [checked]="visualTarget.esQr == 1" (change)="visualTarget.esQr = $any($event.target).checked ? 1 : 0; syncVisualBoxes()" />
                  <label for="vEsQr" style="font-size:11px; font-weight:600; cursor:pointer; margin:0;">📱 Es QR</label>
                </div>
              </div>
              <div *ngIf="visualTarget.esQr == 1" style="background:#eff6ff; padding:8px 10px; border-radius:6px; margin-bottom:10px; border:1px dashed #93c5fd;">
                <label class="form-label" style="font-size:10px; color:#1d4ed8; font-weight:600;">Tamaño QR (mm)</label>
                <input type="number" class="form-control" [(ngModel)]="visualTarget.tamanoQr" (ngModelChange)="syncVisualBoxes()" placeholder="35" min="10" max="200" style="margin-bottom:8px;" />
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px; color:#1d4ed8;">X QR (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeXQr" (ngModelChange)="syncVisualBoxes()" /></div>
                  <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px; color:#1d4ed8;">Y QR (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeYQr" (ngModelChange)="syncVisualBoxes()" /></div>
                </div>
              </div>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">X Texto (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeX" (ngModelChange)="syncVisualBoxes()" /></div>
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Y Texto (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeY" (ngModelChange)="syncVisualBoxes()" /></div>
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px; margin-bottom:12px;" *ngIf="showBox2()">
              <span style="font-weight:700; color:var(--3m-red); font-size:11.5px; display:block; margin-bottom:8px;">Código 2</span>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">X2 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeX2" (ngModelChange)="syncVisualBoxes()" /></div>
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Y2 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeY2" (ngModelChange)="syncVisualBoxes()" /></div>
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px; margin-bottom:12px;" *ngIf="showBox3()">
              <span style="font-weight:700; color:var(--3m-red); font-size:11.5px; display:block; margin-bottom:8px;">Código 3</span>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">X3 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeX3" (ngModelChange)="syncVisualBoxes()" /></div>
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Y3 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeY3" (ngModelChange)="syncVisualBoxes()" /></div>
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px; margin-bottom:12px;" *ngIf="showBox4()">
              <span style="font-weight:700; color:var(--3m-red); font-size:11.5px; display:block; margin-bottom:8px;">Código 4</span>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">X4 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeX4" (ngModelChange)="syncVisualBoxes()" /></div>
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Y4 (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeY4" (ngModelChange)="syncVisualBoxes()" /></div>
              </div>
            </div>

            <div style="border:1px solid var(--gray-200); border-radius:8px; padding:12px;" *ngIf="showMontoBox()">
              <span style="font-weight:700; color:var(--info); font-size:11.5px; display:block; margin-bottom:8px;">Monto Variable</span>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">X (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeXMonto" (ngModelChange)="syncVisualBoxes()" /></div>
                <div class="form-group" style="margin:0;"><label class="form-label" style="font-size:10px;">Y (mm)</label><input type="number" class="form-control" [(ngModel)]="visualTarget.ejeYMonto" (ngModelChange)="syncVisualBoxes()" /></div>
              </div>
            </div>
          </div>

          <!-- Right preview panel -->
          <div class="editor-right">
            <div class="editor-right-header">
              <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
              Vista previa PDF — Arrastra los elementos para posicionar
            </div>
            
            <div class="pdf-scroll-area">
              <div *ngIf="pdfLoading" style="text-align:center; padding:40px;">
                <div class="spinner-sm" style="margin-bottom:8px;"></div>
                <div>Cargando PDF...</div>
              </div>
              <div *ngIf="pdfError" style="background:#fef2f2; color:#dc2626; border:1px solid #fca5a5; padding:20px; border-radius:10px; text-align:center;">
                No se pudo cargar la plantilla PDF: <strong>{{ visualTarget.nombrePdf }}</strong>. Asegúrate de que exista en el servidor.
              </div>

              <div class="pdf-canvas-wrap" [style.visibility]="(!pdfLoading && !pdfError) ? 'visible' : 'hidden'" #pdfCanvasWrap>
                <canvas #pdfCanvas></canvas>

                <!-- Draggable overlays inside canvas wrap -->
                <div *ngFor="let box of draggableBoxes" class="zone-box"
                     [style.left.px]="box.x" [style.top.px]="box.y"
                     [style.width.px]="box.w" [style.height.px]="box.h"
                     (mousedown)="startDragBox($event, box)"
                     [style.border-color]="box.type === 'monto' ? '#0369a1' : (box.type === 'qr' ? '#16a34a' : '#1e1e2e')"
                     [style.background]="box.type === 'monto' ? 'rgba(3,105,161,.08)' : (box.type === 'qr' ? 'rgba(22,163,74,.12)' : 'rgba(30,30,46,.08)')">
                  <div class="zone-label" [style.background]="box.type === 'monto' ? '#0369a1' : (box.type === 'qr' ? '#16a34a' : '#1e1e2e')">{{ box.label }}</div>
                  <div class="zone-demo" *ngIf="box.type !== 'qr'">{{ box.mmX }}x{{ box.mmY }} mm</div>
                  <div class="zone-demo" *ngIf="box.type === 'qr'" style="font-weight:bold; font-size:11px;">📱 QR: {{ visualTarget.tamanoQr || 35 }} mm</div>
                  <div class="zone-resize"
                       [style.background]="box.type === 'monto' ? '#0369a1' : (box.type === 'qr' ? '#16a34a' : '#1e1e2e')"
                       (mousedown)="startResizeBox($event, box)"></div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="modal-footer" style="justify-content:space-between;">
          <button class="btn btn-secondary" [disabled]="testingPdf" (click)="testVisualPdfPrint()" title="Genera el PDF real con FPDF para comprobar las coordenadas actuales antes de guardar">
            {{ testingPdf ? '⏳ Generando prueba...' : '🖨️ Probar Impresión Real (PDF)' }}
          </button>
          <div style="display:flex; gap:10px;">
            <button class="btn btn-secondary" (click)="visualEditorDialog = false">Cancelar</button>
            <button class="btn btn-primary" (click)="applyVisualCoordinates()">Aplicar Coordenadas</button>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ REAL FPDF TEST PREVIEW MODAL ══ -->
    <div class="modal-overlay" *ngIf="testPreviewDialog" style="z-index:1100;" (click)="closeTestPreview()">
      <div class="modal" style="width:min(960px, 96vw); height:90vh; display:grid; grid-template-rows: auto 1fr auto;" (click)="$event.stopPropagation()">
        <div class="modal-header">
          <span class="modal-title">🖨️ Vista Previa Real de Impresión PDF ({{ testPreviewPages }} {{ testPreviewPages === 1 ? 'página' : 'páginas' }})</span>
          <button class="modal-close" (click)="closeTestPreview()">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        <div style="background:#334155; overflow:hidden; display:flex; flex-direction:column;">
          <div style="background:#fef9c3; color:#854d0e; font-size:12px; padding:8px 16px; border-bottom:1px solid #fde047; font-weight:500;">
            ✅ Este PDF fue generado con el motor FPDF real usando tus coordenadas actuales y códigos de muestra (no consume stock). Verifica aquí posición, tamaño de fuente y que no salte de página.
          </div>
          <iframe *ngIf="testPreviewSafeUrl" [src]="testPreviewSafeUrl" style="width:100%; flex:1; border:none; background:#475569;"></iframe>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" (click)="downloadTestPreviewPdf()">⬇️ Descargar PDF de Prueba</button>
          <button class="btn btn-primary" (click)="closeTestPreview()">Cerrar Vista Previa</button>
        </div>
      </div>
    </div>
  `,
  styles: [`
    .editor-columns {
      display: grid;
      grid-template-columns: 320px 1fr;
      overflow: hidden;
      min-height: 0;
    }
    .editor-left {
      overflow-y: auto;
      padding: 20px;
      border-right: 1px solid var(--gray-200);
      background: #fafafb;
    }
    .editor-right {
      display: flex;
      flex-direction: column;
      background: #f1f5f9;
      overflow: hidden;
    }
    .editor-right-header {
      padding: 12px 16px;
      border-bottom: 1px solid var(--gray-200);
      background: #fff;
      font-size: 13px;
      font-weight: 600;
      color: var(--gray-600);
      display: flex;
      align-items: center;
      gap: 8px;
      flex-shrink: 0;
    }
    .pdf-scroll-area {
      flex: 1;
      overflow: auto;
      padding: 20px;
      display: flex;
      align-items: flex-start;
      justify-content: center;
      min-height: 0;
    }
    .pdf-canvas-wrap {
      position: relative;
      display: inline-block;
      box-shadow: 0 4px 20px rgba(0,0,0,.12);
      border-radius: 4px;
      background: white;
      user-select: none;
      flex-shrink: 0;
      overflow: visible;
    }
    .pdf-canvas-wrap canvas { display: block; }
    .zone-box {
      position: absolute;
      border: 2px dashed #1e1e2e;
      background: rgba(30,30,46,.08);
      cursor: move;
      box-sizing: border-box;
      min-width: 20px;
      min-height: 8px;
    }
    .zone-resize {
      position: absolute;
      bottom: 0; right: 0;
      width: 14px; height: 14px;
      background: #1e1e2e;
      cursor: nwse-resize;
      border-radius: 0 0 3px 0;
      z-index: 10;
    }
    .zone-label {
      position: absolute;
      top: -22px; left: 0;
      background: #1e1e2e;
      color: #fff;
      font-size: 10px;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 3px 3px 0 0;
      white-space: nowrap;
    }
    .zone-demo {
      width: 100%; height: 100%;
      display: flex; align-items: center; justify-content: center;
      font-weight: 700; color: var(--gray-800);
      font-size: 10px; pointer-events: none;
      overflow: hidden; white-space: nowrap;
    }
    .filter-tab {
      padding: 7px 14px;
      border-radius: 8px;
      border: 1.5px solid var(--gray-200);
      background: white;
      cursor: pointer;
      font-size: 13px;
      font-weight: 500;
      font-family: inherit;
      color: var(--gray-700);
      transition: all var(--transition);
    }
    .filter-tab:hover { border-color: var(--3m-red); color: var(--3m-red); }
    .filter-tab.active { background: var(--3m-red); color: white; border-color: var(--3m-red); }
  `]
})
export class ProjectsComponent implements OnInit {
  projects: any[] = [];
  filteredProjects: any[] = [];
  project: any = {};
  allClients: any[] = [];
  allRewards: any[] = [];
  availableRewardsOptions: any[] = [];
  associatedRewards: any[] = [];
  selectedRewardToAdd: any = null;
  projectDialog: boolean = false;
  useExternalUrl: boolean = false;
  activeTab: string = 'general';
  searchQuery: string = '';
  availablePdfs: string[] = [];
  uploadingPdf: boolean = false;
  testingPdf: boolean = false;
  testPreviewDialog: boolean = false;
  testPreviewBlobUrl: string = '';
  testPreviewSafeUrl: SafeResourceUrl | null = null;
  testPreviewFileName: string = 'Prueba_Cupon.pdf';
  testPreviewPages: number = 1;

  constructor(private http: HttpClient, private sanitizer: DomSanitizer) {}

  ngOnInit() {
    this.loadProjects();
    this.loadClients();
    this.loadRewards();
    this.loadPdfs();
  }

  loadClients() {
    this.http.get<any[]>('backend/admin_api.php?action=get_clients').subscribe({
      next: data => { this.allClients = Array.isArray(data) ? data : []; },
      error: () => { this.allClients = []; }
    });
  }

  loadProjects() {
    this.http.get<any[]>('backend/admin_api.php?action=get_projects').subscribe(data => {
      this.projects = data;
      this.filteredProjects = data;
    });
  }

  loadRewards() {
    this.http.get<any[]>('backend/admin_api.php?action=get_rewards').subscribe(data => {
      this.allRewards = data;
      this.filterAvailableRewards();
    });
  }

  loadPdfs() {
    this.http.get<string[]>('backend/admin_api.php?action=list_pdfs').subscribe({
      next: data => { this.availablePdfs = data; },
      error: () => { this.availablePdfs = []; }
    });
  }

  onPdfFileUpload(event: Event, targetObj: any) {
    const input = event.target as HTMLInputElement;
    if (!input.files || !input.files.length) return;
    const file = input.files[0];

    if (!file.name.toLowerCase().endsWith('.pdf')) {
      Swal.fire('Archivo inválido', 'Por favor selecciona un archivo con extensión .pdf', 'warning');
      input.value = '';
      return;
    }

    this.uploadingPdf = true;
    const formData = new FormData();
    formData.append('file', file);

    this.http.post<any>('backend/admin_api.php?action=upload_pdf', formData).subscribe({
      next: (res) => {
        this.uploadingPdf = false;
        input.value = '';
        if (res && res.success && res.fileName) {
          if (!this.availablePdfs.includes(res.fileName)) {
            this.availablePdfs = [...this.availablePdfs, res.fileName].sort();
          }
          if (targetObj) {
            targetObj.nombrePdf = res.fileName;
          }
          Swal.fire('PDF Subido', `La plantilla "${res.fileName}" se subió y quedó seleccionada.`, 'success');
        } else {
          Swal.fire('Error', res?.error || 'No se pudo subir el PDF.', 'error');
        }
      },
      error: (err) => {
        this.uploadingPdf = false;
        input.value = '';
        Swal.fire('Error', err?.error?.error || 'Ocurrió un error al subir el archivo PDF.', 'error');
      }
    });
  }

  filterAvailableRewards() {
    this.availableRewardsOptions = this.allRewards.filter(rew => {
      return !this.associatedRewards.some(assoc => assoc.idRecompensa === rew.idRecompensa);
    });
  }

  loadProjectRewards(idProyecto: number) {
    this.http.get<any[]>(`backend/admin_api.php?action=get_project_rewards&idProyecto=${idProyecto}`).subscribe(data => {
      this.associatedRewards = data.map(r => ({
        ...r,
        montoVariable: parseInt(r.montoVariable) || 0
      }));
      this.filterAvailableRewards();
    });
  }

  onTypeChange() {
    if (this.project.multiRecompensa == 1 && (this.activeTab === 'coords' || this.activeTab === 'montos')) {
      this.activeTab = 'rewards';
    } else if (this.project.multiRecompensa != 1 && this.activeTab === 'rewards') {
      this.activeTab = 'general';
    }
    this.filterAvailableRewards();
  }

  toggleExternalUrl(checked: boolean) {
    this.useExternalUrl = checked;
    if (checked) {
      if (!this.project.urlExterna || !String(this.project.urlExterna).trim()) {
        this.project.urlExterna = 'https://qrewards.com.mx/corporativo/?t=';
      }
    } else {
      this.project.urlExterna = '';
    }
  }

  onSearch() {
    const q = this.searchQuery.toLowerCase();
    this.filteredProjects = this.projects.filter(p => {
      return p.Proyecto.toLowerCase().includes(q) || (p.nombrePdf && p.nombrePdf.toLowerCase().includes(q));
    });
  }

  openNew() {
    this.project = {
      idCliente: null,
      idRecompensa: null,
      multiRecompensa: 0,
      urlExterna: '',
      Activo: 1,
      numeroPaginas: 1,
      numeroCodigos: 1,
      numeroParticipaciones: 1,
      montoVariable: '0',
      esQr: 0,
      tamanoQr: 35,
      ejeXQr: null,
      ejeYQr: null
    };
    this.useExternalUrl = false;
    this.associatedRewards = [];
    this.activeTab = 'general';
    this.filterAvailableRewards();
    this.projectDialog = true;
  }

  editProject(project: any) {
    this.project = {
      ...project,
      Activo: parseInt(project.Activo) === 1 ? 1 : 0,
      multiRecompensa: parseInt(project.multiRecompensa) || 0,
      montoVariable: parseInt(project.montoVariable) === 1 ? '1' : '0',
      esQr: parseInt(project.esQr) === 1 ? 1 : 0
    };
    this.useExternalUrl = !!(this.project.urlExterna && String(this.project.urlExterna).trim() !== '');
    this.associatedRewards = [];
    this.activeTab = 'general';
    this.loadProjectRewards(project.idProyecto);
    this.projectDialog = true;
  }

  hideDialog() {
    this.projectDialog = false;
  }

  addRewardRelation() {
    if (!this.selectedRewardToAdd) return;
    
    const newRelation = {
      idRecompensa: this.selectedRewardToAdd.idRecompensa,
      Nombre: this.selectedRewardToAdd.Nombre,
      Activo: 1,
      numeroCodigos: 1,
      nombrePdf: this.project.nombrePdf || '',
      ejeX: this.project.ejeX || null,
      ejeY: this.project.ejeY || null,
      ejeX2: this.project.ejeX2 || null,
      ejeY2: this.project.ejeY2 || null,
      ejeX3: this.project.ejeX3 || null,
      ejeY3: this.project.ejeY3 || null,
      ejeX4: this.project.ejeX4 || null,
      ejeY4: this.project.ejeY4 || null,
      ejeXMonto: this.project.ejeXMonto || null,
      ejeYMonto: this.project.ejeYMonto || null,
      montoVariable: parseInt(this.project.montoVariable) || 0,
      fuenteTexto: this.project.fuenteTexto || 12,
      colorTexto: this.project.colorTexto || null,
      colorTextoMonto: this.project.colorTextoMonto || null,
      fuenteTextoMonto: this.project.fuenteTextoMonto || 12,
      MontoRecarga: this.project.MontoRecarga || null,
      numeroPaginas: this.project.numeroPaginas || 1,
      esQr: this.project.esQr || 0,
      tamanoQr: this.project.tamanoQr || 35,
      ejeXQr: this.project.ejeXQr || null,
      ejeYQr: this.project.ejeYQr || null
    };

    this.associatedRewards.push(newRelation);
    this.selectedRewardToAdd = null;
    this.filterAvailableRewards();
  }

  removeRewardRelation(index: number) {
    this.associatedRewards.splice(index, 1);
    this.filterAvailableRewards();
  }

  saveProject() {
    if (!this.project.Proyecto) {
      Swal.fire('Error', 'El nombre del proyecto es requerido.', 'error');
      return;
    }

    this.http.post('backend/admin_api.php?action=save_project', this.project).subscribe({
      next: (res: any) => {
        const idProyecto = res.idProyecto;
        
        if (this.project.multiRecompensa == 1) {
          const payload = {
            idProyecto: idProyecto,
            rewards: this.associatedRewards
          };
          
          this.http.post('backend/admin_api.php?action=save_project_rewards', payload).subscribe({
            next: () => {
              this.projectDialog = false;
              this.loadProjects();
              Swal.fire('Guardado', 'El proyecto y sus recompensas fueron guardados.', 'success');
            },
            error: () => {
              Swal.fire('Error', 'Se guardó el proyecto pero falló el registro de recompensas.', 'warning');
            }
          });
        } else {
          this.projectDialog = false;
          this.loadProjects();
          Swal.fire('Guardado', 'El proyecto ha sido guardado con éxito.', 'success');
        }
      },
      error: () => {
        Swal.fire('Error', 'No se pudo guardar el proyecto.', 'error');
      }
    });
  }

  deleteProject(project: any) {
    Swal.fire({
      title: '¿Estás seguro?',
      text: `Esta acción eliminará el proyecto "${project.Proyecto}" y todas sus asociaciones.`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#e31b23',
      cancelButtonColor: '#64748b',
      confirmButtonText: 'Sí, eliminar',
      cancelButtonText: 'Cancelar'
    }).then((result) => {
      if (result.isConfirmed) {
        this.http.get(`backend/admin_api.php?action=delete_project&id=${project.idProyecto}`).subscribe({
          next: () => {
            this.loadProjects();
            Swal.fire('Eliminado', 'El proyecto ha sido borrado.', 'success');
          },
          error: () => {
            Swal.fire('Error', 'No se pudo eliminar el proyecto.', 'error');
          }
        });
      }
    });
  }

  // --- VISUAL EDITOR STATE & METHODS ---
  @ViewChild('pdfCanvas') pdfCanvasRef!: ElementRef<HTMLCanvasElement>;
  @ViewChild('pdfCanvasWrap') pdfCanvasWrapRef!: ElementRef<HTMLElement>;

  pdfLoading = false;
  pdfError = false;
  pdfScale = 1;
  visualTarget: any = {};
  visualEditorDialog = false;
  visualEditorTitle = '';
  isEditingRelation = false;
  editingRelationIndex: number = -1;
  draggableBoxes: any[] = [];

  // Dragging state
  draggedBox: any = null;
  dragStartX: number = 0;
  dragStartY: number = 0;
  boxStartX: number = 0;
  boxStartY: number = 0;

  showBox2() {
    const num = this.isEditingRelation ? (this.visualTarget.numeroCodigos || 1) : (this.project.numeroCodigos || 1);
    return num >= 2;
  }
  showBox3() {
    const num = this.isEditingRelation ? (this.visualTarget.numeroCodigos || 1) : (this.project.numeroCodigos || 1);
    return num >= 3;
  }
  showBox4() {
    const num = this.isEditingRelation ? (this.visualTarget.numeroCodigos || 1) : (this.project.numeroCodigos || 1);
    const mainNum = this.project.numeroCodigos || 1;
    return (this.isEditingRelation ? num : mainNum) >= 4;
  }
  showMontoBox() {
    return this.visualTarget.montoVariable == 1 || this.visualTarget.montoVariable === '1';
  }

  loadPdfJs(): Promise<any> {
    return new Promise((resolve) => {
      if ((window as any).pdfjsLib) {
        resolve((window as any).pdfjsLib);
        return;
      }
      const script = document.createElement('script');
      script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
      script.onload = () => {
        const pdfjsLib = (window as any).pdfjsLib;
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        resolve(pdfjsLib);
      };
      document.head.appendChild(script);
    });
  }

  async openVisualEditor(relation?: any, index?: number) {
    if (relation) {
      this.isEditingRelation = true;
      this.editingRelationIndex = index!;
      this.visualTarget = { ...relation };
      this.visualEditorTitle = `Recompensa: ${relation.Nombre}`;
    } else {
      this.isEditingRelation = false;
      this.visualTarget = { ...this.project };
      this.visualEditorTitle = `Proyecto: ${this.project.Proyecto || 'Sin nombre'}`;
    }

    if (!this.visualTarget.nombrePdf) {
      Swal.fire('Error', 'Por favor especifica primero el nombre de la plantilla PDF.', 'error');
      return;
    }

    this.visualEditorDialog = true;
    this.pdfLoading = true;
    this.pdfError = false;
    this.draggableBoxes = [];

    try {
      const pdfjsLib = await this.loadPdfJs();
      const pdfUrl = 'backend/admin_api.php?action=get_pdf&file=' + encodeURIComponent(this.visualTarget.nombrePdf);
      
      this.http.get(pdfUrl, { responseType: 'arraybuffer' }).subscribe({
        next: async (arrayBuffer: ArrayBuffer) => {
          try {
            const data = new Uint8Array(arrayBuffer);
            const doc = await pdfjsLib.getDocument({ data }).promise;
            const page = await doc.getPage(1);
            
            setTimeout(async () => {
              const canvas = this.pdfCanvasRef.nativeElement;
              const ctx = canvas.getContext('2d')!;
              const viewportNative = page.getViewport({ scale: 1 });
              
              const scale = Math.min(650 / viewportNative.width, 1.5);
              this.pdfScale = scale;
              
              const viewport = page.getViewport({ scale });
              canvas.width = viewport.width;
              canvas.height = viewport.height;
              
              await page.render({ canvasContext: ctx, viewport }).promise;
              
              this.pdfLoading = false;
              this.syncVisualBoxes();
            }, 300);
          } catch (e) {
            console.error('Error parsing PDF data:', e);
            this.pdfLoading = false;
            this.pdfError = true;
          }
        },
        error: (err) => {
          console.error('Error downloading PDF:', err);
          this.pdfLoading = false;
          this.pdfError = true;
        }
      });

    } catch (e) {
      console.error(e);
      this.pdfLoading = false;
      this.pdfError = true;
    }
  }

  // FPDF Write(10, text) imprime la línea base en Y_fpdf + 5 + 0.3*fontMm,
  // por lo que el borde superior visual de las letras queda en: Y_visual = Y_fpdf + 5 - 0.5*fontMm.
  // Compensamos ese desplazamiento de ~4-5 mm para que la caja arrastrada en el Diseñador coincida 1:1 con el texto impreso.
  private fpdfYToVisualMm(fpdfY: any, fontPt: number): number {
    const hasVal = fpdfY !== null && fpdfY !== undefined && fpdfY !== '';
    const y = hasVal ? Number(fpdfY) : 50;
    const fontMm = fontPt * (25.4 / 72);
    return y + 5 - 0.5 * fontMm;
  }

  private visualPxToFpdfMm(pxY: number, fontPt: number): number {
    const visualMm = pxY / this.pdfScale * (25.4 / 72);
    const fontMm = fontPt * (25.4 / 72);
    return Math.round(visualMm - 5 + 0.5 * fontMm);
  }

  syncVisualBoxes() {
    const scale = this.pdfScale;
    const hasCoord = (v: any) => v !== null && v !== undefined && v !== '';
    const toPx = (mm: number) => mm / (25.4 / 72) * scale;

    const fontPt = parseFloat(this.visualTarget.fuenteTexto) || 12;
    const boxH = Math.max(10, Math.round(fontPt * scale * 1.15));
    const boxW = Math.max(36, Math.round(fontPt * scale * 0.58 * 14));
    const montoFontPt = parseFloat(this.visualTarget.fuenteTextoMonto) || fontPt;
    const montoW = Math.max(32, Math.round(montoFontPt * scale * 0.58 * 8));

    const boxes: any[] = [];
    
    const isQr = (this.visualTarget.esQr == 1);
    const qrSizeMm = parseFloat(this.visualTarget.tamanoQr) || 35;
    const qrPx = Math.round(toPx(qrSizeMm));

    if (isQr) {
      const qrMmX = hasCoord(this.visualTarget.ejeXQr)
                    ? Number(this.visualTarget.ejeXQr)
                    : (hasCoord(this.visualTarget.ejeX) ? Number(this.visualTarget.ejeX) : 50);
      const qrMmY = hasCoord(this.visualTarget.ejeYQr)
                    ? Number(this.visualTarget.ejeYQr)
                    : (hasCoord(this.visualTarget.ejeY) ? Number(this.visualTarget.ejeY) : 50);
      boxes.push({
        id: 'boxQr',
        label: 'Código QR',
        type: 'qr',
        fontPt: fontPt,
        w: qrPx,
        h: qrPx,
        x: toPx(qrMmX),
        y: toPx(qrMmY),
        mmX: qrMmX,
        mmY: qrMmY
      });
    }

    const x1 = hasCoord(this.visualTarget.ejeX) ? Number(this.visualTarget.ejeX) : 50;
    const y1 = hasCoord(this.visualTarget.ejeY) ? Number(this.visualTarget.ejeY) : 50;
    boxes.push({
      id: 'box1',
      label: isQr ? 'Código 1 (Texto)' : 'Código 1',
      type: 'codigo',
      fontPt: fontPt,
      w: boxW,
      h: boxH,
      x: toPx(x1),
      y: toPx(this.fpdfYToVisualMm(y1, fontPt)),
      mmX: x1,
      mmY: y1
    });

    if (this.showBox2()) {
      const x2 = hasCoord(this.visualTarget.ejeX2) ? Number(this.visualTarget.ejeX2) : 50;
      const y2 = hasCoord(this.visualTarget.ejeY2) ? Number(this.visualTarget.ejeY2) : 50;
      boxes.push({
        id: 'box2',
        label: 'Código 2',
        type: 'codigo',
        fontPt: fontPt,
        w: boxW,
        h: boxH,
        x: toPx(x2),
        y: toPx(this.fpdfYToVisualMm(y2, fontPt)),
        mmX: x2,
        mmY: y2
      });
    }

    if (this.showBox3()) {
      const x3 = hasCoord(this.visualTarget.ejeX3) ? Number(this.visualTarget.ejeX3) : 50;
      const y3 = hasCoord(this.visualTarget.ejeY3) ? Number(this.visualTarget.ejeY3) : 50;
      boxes.push({
        id: 'box3',
        label: 'Código 3',
        type: 'codigo',
        fontPt: fontPt,
        w: boxW,
        h: boxH,
        x: toPx(x3),
        y: toPx(this.fpdfYToVisualMm(y3, fontPt)),
        mmX: x3,
        mmY: y3
      });
    }

    if (this.showBox4()) {
      const x4 = hasCoord(this.visualTarget.ejeX4) ? Number(this.visualTarget.ejeX4) : 50;
      const y4 = hasCoord(this.visualTarget.ejeY4) ? Number(this.visualTarget.ejeY4) : 50;
      boxes.push({
        id: 'box4',
        label: 'Código 4',
        type: 'codigo',
        fontPt: fontPt,
        w: boxW,
        h: boxH,
        x: toPx(x4),
        y: toPx(this.fpdfYToVisualMm(y4, fontPt)),
        mmX: x4,
        mmY: y4
      });
    }

    if (this.showMontoBox()) {
      const xm = hasCoord(this.visualTarget.ejeXMonto) ? Number(this.visualTarget.ejeXMonto) : 50;
      const ym = hasCoord(this.visualTarget.ejeYMonto) ? Number(this.visualTarget.ejeYMonto) : 50;
      const montoH = Math.max(10, Math.round(montoFontPt * scale * 1.15));
      boxes.push({
        id: 'boxMonto',
        label: 'Monto',
        type: 'monto',
        fontPt: montoFontPt,
        w: montoW,
        h: montoH,
        x: toPx(xm),
        y: toPx(this.fpdfYToVisualMm(ym, montoFontPt)),
        mmX: xm,
        mmY: ym
      });
    }

    this.draggableBoxes = boxes;
  }

  startDragBox(event: MouseEvent, box: any) {
    // Don't initiate drag if clicking the resize handle
    const target = event.target as HTMLElement;
    if (target.classList.contains('zone-resize')) return;

    event.preventDefault();
    event.stopPropagation();
    this.draggedBox = box;
    this.dragStartX = event.clientX;
    this.dragStartY = event.clientY;
    this.boxStartX = box.x;
    this.boxStartY = box.y;

    const mouseMoveHandler = (e: MouseEvent) => {
      if (!this.draggedBox) return;
      const dx = e.clientX - this.dragStartX;
      const dy = e.clientY - this.dragStartY;
      
      let newX = this.boxStartX + dx;
      let newY = this.boxStartY + dy;

      const canvas = this.pdfCanvasRef?.nativeElement;
      if (canvas) {
        newX = Math.max(0, Math.min(newX, canvas.width - box.w));
        newY = Math.max(0, Math.min(newY, canvas.height - box.h));
      }

      this.draggedBox.x = newX;
      this.draggedBox.y = newY;

      this.draggedBox.mmX = Math.round(newX / this.pdfScale * (25.4 / 72));
      if (this.draggedBox.type === 'qr') {
        this.draggedBox.mmY = Math.round(newY / this.pdfScale * (25.4 / 72));
        this.visualTarget.ejeXQr = this.draggedBox.mmX;
        this.visualTarget.ejeYQr = this.draggedBox.mmY;
      } else {
        this.draggedBox.mmY = this.visualPxToFpdfMm(newY, this.draggedBox.fontPt || 12);
        if (this.draggedBox.id === 'box1') { this.visualTarget.ejeX = this.draggedBox.mmX; this.visualTarget.ejeY = this.draggedBox.mmY; }
        else if (this.draggedBox.id === 'box2') { this.visualTarget.ejeX2 = this.draggedBox.mmX; this.visualTarget.ejeY2 = this.draggedBox.mmY; }
        else if (this.draggedBox.id === 'box3') { this.visualTarget.ejeX3 = this.draggedBox.mmX; this.visualTarget.ejeY3 = this.draggedBox.mmY; }
        else if (this.draggedBox.id === 'box4') { this.visualTarget.ejeX4 = this.draggedBox.mmX; this.visualTarget.ejeY4 = this.draggedBox.mmY; }
        else if (this.draggedBox.id === 'boxMonto') { this.visualTarget.ejeXMonto = this.draggedBox.mmX; this.visualTarget.ejeYMonto = this.draggedBox.mmY; }
      }
    };

    const mouseUpHandler = () => {
      this.draggedBox = null;
      document.removeEventListener('mousemove', mouseMoveHandler);
      document.removeEventListener('mouseup', mouseUpHandler);
    };

    document.addEventListener('mousemove', mouseMoveHandler);
    document.addEventListener('mouseup', mouseUpHandler);
  }

  startResizeBox(event: MouseEvent, box: any) {
    event.preventDefault();
    event.stopPropagation();

    const startMouseX = event.clientX;
    const startMouseY = event.clientY;
    const startW = box.w;
    const startH = box.h;

    const mouseMoveHandler = (e: MouseEvent) => {
      box.w = Math.max(40, startW + (e.clientX - startMouseX));
      box.h = Math.max(20, startH + (e.clientY - startMouseY));
    };

    const mouseUpHandler = () => {
      document.removeEventListener('mousemove', mouseMoveHandler);
      document.removeEventListener('mouseup', mouseUpHandler);
    };

    document.addEventListener('mousemove', mouseMoveHandler);
    document.addEventListener('mouseup', mouseUpHandler);
  }

  applyVisualCoordinates() {
    this.draggableBoxes.forEach(box => {
      if (box.id === 'boxQr') {
        this.visualTarget.ejeXQr = box.mmX;
        this.visualTarget.ejeYQr = box.mmY;
        if (this.pdfScale > 0) {
          const mmFromPx = Math.round((box.w / this.pdfScale) * (25.4 / 72));
          if (mmFromPx > 0) {
            this.visualTarget.tamanoQr = mmFromPx;
          }
        }
      } else if (box.id === 'box1') {
        this.visualTarget.ejeX = box.mmX;
        this.visualTarget.ejeY = box.mmY;
      } else if (box.id === 'box2') {
        this.visualTarget.ejeX2 = box.mmX;
        this.visualTarget.ejeY2 = box.mmY;
      } else if (box.id === 'box3') {
        this.visualTarget.ejeX3 = box.mmX;
        this.visualTarget.ejeY3 = box.mmY;
      } else if (box.id === 'box4') {
        this.visualTarget.ejeX4 = box.mmX;
        this.visualTarget.ejeY4 = box.mmY;
      } else if (box.id === 'boxMonto') {
        this.visualTarget.ejeXMonto = box.mmX;
        this.visualTarget.ejeYMonto = box.mmY;
      }
    });

    if (this.isEditingRelation) {
      this.associatedRewards[this.editingRelationIndex] = { ...this.visualTarget };
    } else {
      this.project = { ...this.visualTarget };
    }

    this.visualEditorDialog = false;
    Swal.fire('Coordenadas Aplicadas', 'Presiona "Guardar Proyecto" para guardar los cambios de forma definitiva.', 'info');
  }

  private syncBoxesIntoVisualTarget() {
    this.draggableBoxes.forEach(box => {
      if (box.id === 'boxQr') {
        this.visualTarget.ejeXQr = box.mmX;
        this.visualTarget.ejeYQr = box.mmY;
        if (this.pdfScale > 0) {
          const mmFromPx = Math.round((box.w / this.pdfScale) * (25.4 / 72));
          if (mmFromPx > 0) {
            this.visualTarget.tamanoQr = mmFromPx;
          }
        }
      } else if (box.id === 'box1') {
        this.visualTarget.ejeX = box.mmX;
        this.visualTarget.ejeY = box.mmY;
      } else if (box.id === 'box2') {
        this.visualTarget.ejeX2 = box.mmX;
        this.visualTarget.ejeY2 = box.mmY;
      } else if (box.id === 'box3') {
        this.visualTarget.ejeX3 = box.mmX;
        this.visualTarget.ejeY3 = box.mmY;
      } else if (box.id === 'box4') {
        this.visualTarget.ejeX4 = box.mmX;
        this.visualTarget.ejeY4 = box.mmY;
      } else if (box.id === 'boxMonto') {
        this.visualTarget.ejeXMonto = box.mmX;
        this.visualTarget.ejeYMonto = box.mmY;
      }
    });
  }

  testVisualPdfPrint() {
    this.syncBoxesIntoVisualTarget();
    this.testPdfPrint(this.visualTarget);
  }

  testPdfPrint(targetConfig: any) {
    if (!targetConfig || !targetConfig.nombrePdf) {
      Swal.fire('Plantilla requerida', 'Selecciona o sube primero una plantilla PDF para generar la impresión de prueba.', 'warning');
      return;
    }

    this.testingPdf = true;
    const payload = {
      ...targetConfig,
      idProyecto: this.project?.idProyecto || 0,
      idRecompensa: targetConfig.idRecompensa || this.project?.idRecompensa || 0,
      numeroCodigos: targetConfig.numeroCodigos || this.project?.numeroCodigos || 1
    };

    this.http.post<any>('backend/admin_api.php?action=test_pdf_preview', payload).subscribe({
      next: (res) => {
        this.testingPdf = false;
        if (!res || res.error || !res.pdfBase64) {
          Swal.fire('Error', res?.error || 'No se pudo generar la prueba de impresión.', 'error');
          return;
        }

        const byteChars = atob(res.pdfBase64);
        const byteNumbers = new Uint8Array(byteChars.length);
        for (let i = 0; i < byteChars.length; i++) {
          byteNumbers[i] = byteChars.charCodeAt(i);
        }
        const blob = new Blob([byteNumbers], { type: 'application/pdf' });

        if (this.testPreviewBlobUrl) {
          URL.revokeObjectURL(this.testPreviewBlobUrl);
        }
        this.testPreviewBlobUrl = URL.createObjectURL(blob);
        this.testPreviewSafeUrl = this.sanitizer.bypassSecurityTrustResourceUrl(this.testPreviewBlobUrl);
        this.testPreviewFileName = res.fileName || 'Prueba_Cupon.pdf';
        this.testPreviewPages = res.pages || 1;
        this.testPreviewDialog = true;
      },
      error: () => {
        this.testingPdf = false;
        Swal.fire('Error', 'Hubo un problema al generar el PDF de prueba.', 'error');
      }
    });
  }

  downloadTestPreviewPdf() {
    if (!this.testPreviewBlobUrl) return;
    const link = document.createElement('a');
    link.style.display = 'none';
    link.href = this.testPreviewBlobUrl;
    link.setAttribute('download', this.testPreviewFileName);
    document.body.appendChild(link);
    link.click();
    setTimeout(() => link.remove(), 300);
  }

  closeTestPreview() {
    this.testPreviewDialog = false;
    if (this.testPreviewBlobUrl) {
      URL.revokeObjectURL(this.testPreviewBlobUrl);
      this.testPreviewBlobUrl = '';
    }
    this.testPreviewSafeUrl = null;
  }
}
