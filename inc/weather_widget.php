<?php
/**
 * inc/weather_widget.php
 * Botón discreto en página principal + Modal completo de Tiempo, Lluvia,
 * Temperatura, Polen, Contaminación, Previsión 7 días y Fases de la Luna simuladas.
 */
?>
<!-- ═══ BARRA DISCRETA DE TIEMPO, AIRE, POLEN Y LUNA (MORATALLA) ═══ -->
<div class="mw-bar-wrap">
    <div class="container">
        <button type="button" id="mwOpenTrigger" class="mw-trigger-pill" onclick="openMoratallaWeatherModal()" aria-label="Consultar el tiempo, lluvia, polen, contaminación y fase lunar en Moratalla">
            <span class="mw-trigger-left">
                <span class="mw-trigger-icon" id="mwTriggerIcon"><i class="fas fa-cloud-sun"></i></span>
                <span class="mw-trigger-kicker">Meteorología</span>
                <span class="mw-trigger-loc">Moratalla</span>
                <span class="mw-trigger-sep">·</span>
                <span class="mw-trigger-temp" id="mwTriggerTemp">--°C</span>
                <span class="mw-trigger-desc hide-mobile-xs" id="mwTriggerDesc">Cargando previsión...</span>
            </span>
            <span class="mw-trigger-right">
                <span class="mw-mini-chip" id="mwTriggerRain" title="Probabilidad de lluvia hoy" style="display:none;">
                    <i class="fas fa-droplet"></i> <span></span>
                </span>
                <span class="mw-mini-chip mw-mini-aqi" id="mwTriggerAqi" title="Calidad del aire" style="display:none;">
                    <i class="fas fa-wind"></i> <span></span>
                </span>
                <span class="mw-mini-moon" id="mwTriggerMoon" title="Fase lunar actual">
                    <canvas id="mwMiniMoonCanvas" width="20" height="20"></canvas>
                </span>
                <span class="mw-trigger-cta">
                    <span>Tiempo, Polen y Luna</span>
                    <i class="fas fa-chevron-right"></i>
                </span>
            </span>
        </button>
    </div>
</div>

<!-- ═══ MODAL CENTRO METEOROLÓGICO Y LUNAR DE MORATALLA ═══ -->
<div id="moratallaWeatherModal" class="mw-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="mwModalTitle" style="display:none;">
    <div class="mw-modal-dialog" onclick="event.stopPropagation()">
        <div class="mw-modal-header">
            <div class="mw-modal-title-group">
                <div class="mw-modal-kicker"><i class="fas fa-map-marker-alt"></i> Moratalla, Región de Murcia (38.19° N, 1.89° O)</div>
                <h2 id="mwModalTitle">Tiempo, Aire, Polen y Fase Lunar</h2>
            </div>
            <div class="mw-modal-actions">
                <button type="button" class="mw-icon-btn" id="mwRefreshBtn" onclick="loadMoratallaWeatherData(true)" title="Actualizar datos">
                    <i class="fas fa-sync-alt"></i>
                </button>
                <button type="button" class="mw-icon-btn mw-close-btn" onclick="closeMoratallaWeatherModal()" aria-label="Cerrar ventana">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <div class="mw-tabs" role="tablist">
            <button type="button" class="mw-tab-btn active" data-mw-tab="weather" onclick="switchMwTab('weather', this)">
                <i class="fas fa-cloud-sun-rain"></i> Tiempo y Previsión
            </button>
            <button type="button" class="mw-tab-btn" data-mw-tab="air" onclick="switchMwTab('air', this)">
                <i class="fas fa-lungs"></i> Contaminación y Polen
            </button>
            <button type="button" class="mw-tab-btn" data-mw-tab="moon" onclick="switchMwTab('moon', this)">
                <i class="fas fa-moon"></i> Fase Lunar
            </button>
        </div>

        <div class="mw-modal-body">
            <!-- TAB 1: TIEMPO Y PREVISIÓN -->
            <div id="mw-pane-weather" class="mw-tab-pane active">
                <div id="mwWeatherLoading" class="mw-loading-box">
                    <i class="fas fa-spinner fa-spin"></i> Consultando estación meteorológica de Moratalla...
                </div>
                <div id="mwWeatherError" class="mw-error-box" style="display:none;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>No se pudieron cargar los datos meteorológicos en este momento.</span>
                    <button type="button" onclick="loadMoratallaWeatherData(true)">Reintentar</button>
                </div>
                <div id="mwWeatherContent" style="display:none;">
                    <div class="mw-current-hero">
                        <div class="mw-current-main">
                            <div class="mw-current-icon" id="mwCurIcon"></div>
                            <div>
                                <div class="mw-current-temp" id="mwCurTemp">--°</div>
                                <div class="mw-current-desc" id="mwCurDesc">--</div>
                                <div class="mw-current-feels" id="mwCurFeels">Sensación: --°</div>
                            </div>
                        </div>
                        <div class="mw-current-metrics">
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-tint"></i> Lluvia ahora</span>
                                <span class="mw-m-val" id="mwCurRain">0 mm</span>
                            </div>
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-water"></i> Humedad</span>
                                <span class="mw-m-val" id="mwCurHum">--%</span>
                            </div>
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-wind"></i> Viento</span>
                                <span class="mw-m-val" id="mwCurWind">-- km/h</span>
                            </div>
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-sun"></i> Índice UV máx.</span>
                                <span class="mw-m-val" id="mwCurUv">--</span>
                            </div>
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-tachometer-alt"></i> Presión</span>
                                <span class="mw-m-val" id="mwCurPres">-- hPa</span>
                            </div>
                            <div class="mw-metric">
                                <span class="mw-m-label"><i class="fas fa-clock"></i> Sol hoy</span>
                                <span class="mw-m-val" id="mwCurSun">-- / --</span>
                            </div>
                        </div>
                    </div>

                    <h3 class="mw-section-title"><i class="fas fa-clock"></i> Próximas 24 horas</h3>
                    <div class="mw-hourly-strip" id="mwHourlyStrip"></div>

                    <h3 class="mw-section-title"><i class="fas fa-calendar-week"></i> Previsión 7 días</h3>
                    <div class="mw-daily-list" id="mwDailyList"></div>
                </div>
            </div>

            <!-- TAB 2: CONTAMINACIÓN Y POLEN -->
            <div id="mw-pane-air" class="mw-tab-pane">
                <div id="mwAirLoading" class="mw-loading-box">
                    <i class="fas fa-spinner fa-spin"></i> Consultando calidad del aire y niveles de polen...
                </div>
                <div id="mwAirError" class="mw-error-box" style="display:none;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>No hay datos de calidad del aire disponibles ahora mismo.</span>
                </div>
                <div id="mwAirContent" style="display:none;">
                    <div class="mw-aqi-banner" id="mwAqiBanner">
                        <div class="mw-aqi-score-box">
                            <span class="mw-aqi-num" id="mwAqiNum">--</span>
                            <span class="mw-aqi-unit">EAQI</span>
                        </div>
                        <div class="mw-aqi-info">
                            <div class="mw-aqi-label" id="mwAqiLabel">Calidad del aire: --</div>
                            <p class="mw-aqi-advice" id="mwAqiAdvice">--</p>
                        </div>
                    </div>

                    <h3 class="mw-section-title"><i class="fas fa-smog"></i> Partículas y Gases Contaminantes</h3>
                    <div class="mw-pollutants-grid" id="mwPollutantsGrid"></div>

                    <h3 class="mw-section-title"><i class="fas fa-seedling"></i> Niveles de Polen en Moratalla (granos/m³)</h3>
                    <div class="mw-pollen-grid" id="mwPollenGrid"></div>
                    <p class="mw-pollen-note" id="mwPollenNote">
                        <i class="fas fa-info-circle"></i> Datos del modelo europeo Copernicus (CAMS). En meses fríos o fuera de floración, la concentración suele ser 0 granos/m³.
                    </p>
                </div>
            </div>

            <!-- TAB 3: FASES DE LA LUNA SIMULADA -->
            <div id="mw-pane-moon" class="mw-tab-pane">
                <div class="mw-moon-stage">
                    <div class="mw-moon-canvas-wrap">
                        <canvas id="mwMoonCanvas" width="240" height="240"></canvas>
                        <div class="mw-moon-date-badge" id="mwMoonDateLabel">Hoy</div>
                    </div>
                    <div class="mw-moon-details">
                        <div class="mw-moon-phase-name" id="mwMoonPhaseName">--</div>
                        <div class="mw-moon-stats">
                            <div class="mw-moon-stat">
                                <span>Iluminación</span>
                                <strong id="mwMoonIllum">--%</strong>
                            </div>
                            <div class="mw-moon-stat">
                                <span>Edad lunar</span>
                                <strong id="mwMoonAge">-- días</strong>
                            </div>
                            <div class="mw-moon-stat">
                                <span>Próx. Luna Llena</span>
                                <strong id="mwNextFull">--</strong>
                            </div>
                            <div class="mw-moon-stat">
                                <span>Próx. Luna Nueva</span>
                                <strong id="mwNextNew">--</strong>
                            </div>
                        </div>

                        <div class="mw-moon-sim-controls">
                            <label for="mwMoonOffsetRange">
                                <i class="fas fa-sliders-h"></i> Simular fase lunar: <strong id="mwMoonOffsetText">Hoy</strong>
                            </label>
                            <div class="mw-moon-slider-row">
                                <button type="button" class="mw-sim-step" onclick="shiftMoonSim(-1)">-1 día</button>
                                <input type="range" id="mwMoonOffsetRange" min="-15" max="15" value="0" oninput="updateMoonSimulator(parseInt(this.value, 10))">
                                <button type="button" class="mw-sim-step" onclick="shiftMoonSim(1)">+1 día</button>
                                <button type="button" class="mw-sim-reset" onclick="updateMoonSimulator(0)">Hoy</button>
                            </div>
                        </div>
                    </div>
                </div>

                <h3 class="mw-section-title" style="margin-top:1.25rem;"><i class="fas fa-sync"></i> Ciclo Lunar Completo (29,5 días)</h3>
                <div class="mw-moon-cycle-strip" id="mwMoonCycleStrip"></div>
            </div>
        </div>

        <div class="mw-modal-footer">
            <span id="mwUpdatedAt"><i class="fas fa-satellite-dish"></i> Fuente: Open-Meteo &amp; Copernicus CAMS (datos abiertos)</span>
            <span>Cálculo lunar astronómico en tiempo real</span>
        </div>
    </div>
</div>

<style>
.mw-bar-wrap {
    margin: 0.75rem 0 0.25rem;
}
.mw-trigger-pill {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 16px;
    background: rgba(255, 255, 255, 0.92);
    border: 1px solid rgba(45, 106, 79, 0.22);
    border-radius: 999px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
    cursor: pointer;
    font-family: inherit;
    color: #1f2937;
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    text-align: left;
}
.mw-trigger-pill:hover {
    transform: translateY(-1px);
    border-color: var(--primary, #2d6a4f);
    box-shadow: 0 5px 16px rgba(45, 106, 79, 0.12);
}
.mw-trigger-left, .mw-trigger-right {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}
.mw-trigger-icon {
    color: var(--primary, #2d6a4f);
    font-size: 1.05rem;
    display: inline-flex;
    align-items: center;
}
.mw-trigger-kicker {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 2px 8px;
    border-radius: 999px;
    background: rgba(45, 106, 79, 0.12);
    color: var(--primary, #1b4332);
    white-space: nowrap;
}
.mw-trigger-loc {
    font-weight: 700;
    font-size: 0.88rem;
    color: var(--primary, #1b4332);
}
.mw-trigger-sep { color: #9ca3af; }
.mw-trigger-temp {
    font-weight: 800;
    font-size: 0.95rem;
    color: #111827;
}
.mw-trigger-desc {
    font-size: 0.84rem;
    color: #4b5563;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.mw-mini-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 3px 9px;
    border-radius: 999px;
    background: #eff6ff;
    color: #1d4ed8;
}
.mw-mini-aqi {
    background: #ecfdf5;
    color: #047857;
}
.mw-mini-moon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: #0f172a;
    padding: 2px;
}
.mw-trigger-cta {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--primary, #2d6a4f);
    color: #fff;
    font-size: 0.78rem;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 999px;
    white-space: nowrap;
}

/* Modal */
.mw-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 10050;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(5px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.mw-modal-dialog {
    width: 100%;
    max-width: 860px;
    max-height: 90vh;
    background: #ffffff;
    border-radius: 18px;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.28);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    animation: mwPopIn 0.2s ease-out;
}
@keyframes mwPopIn {
    from { opacity: 0; transform: translateY(10px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.mw-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 16px 22px;
    background: linear-gradient(135deg, #1b4332 0%, #2d6a4f 100%);
    color: #fff;
}
.mw-modal-kicker {
    font-size: 0.76rem;
    opacity: 0.85;
    margin-bottom: 2px;
}
.mw-modal-header h2 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 700;
    color: #fff;
}
.mw-modal-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}
.mw-icon-btn {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid rgba(255,255,255,0.28);
    background: rgba(255,255,255,0.12);
    color: #fff;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s;
}
.mw-icon-btn:hover { background: rgba(255,255,255,0.25); }

.mw-tabs {
    display: flex;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    padding: 0 16px;
    gap: 6px;
    overflow-x: auto;
}
.mw-tab-btn {
    border: none;
    background: transparent;
    padding: 12px 14px;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 600;
    color: #475569;
    cursor: pointer;
    border-bottom: 3px solid transparent;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.mw-tab-btn.active {
    color: #1b4332;
    border-bottom-color: #2d6a4f;
}
.mw-modal-body {
    padding: 18px 22px;
    overflow-y: auto;
    flex: 1;
}
.mw-tab-pane { display: none; }
.mw-tab-pane.active { display: block; }

.mw-loading-box, .mw-error-box {
    padding: 2rem;
    text-align: center;
    color: #475569;
    font-size: 0.95rem;
}
.mw-error-box { color: #b91c1c; display: flex; flex-direction: column; align-items: center; gap: 10px; }
.mw-error-box button {
    background: #2d6a4f; color: #fff; border: none; padding: 7px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;
}

.mw-current-hero {
    display: grid;
    grid-template-columns: 1fr 1.35fr;
    gap: 16px;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfeff 100%);
    border: 1px solid #d1fae5;
    border-radius: 14px;
    padding: 16px;
    margin-bottom: 18px;
}
.mw-current-main {
    display: flex;
    align-items: center;
    gap: 14px;
}
.mw-current-icon {
    font-size: 2.9rem;
    color: #2d6a4f;
    width: 60px;
    text-align: center;
}
.mw-current-temp {
    font-size: 2.4rem;
    font-weight: 800;
    line-height: 1;
    color: #0f172a;
}
.mw-current-desc {
    font-size: 0.98rem;
    font-weight: 600;
    color: #1e293b;
    margin-top: 4px;
}
.mw-current-feels {
    font-size: 0.82rem;
    color: #475569;
    margin-top: 2px;
}
.mw-current-metrics {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
}
.mw-metric {
    background: rgba(255,255,255,0.82);
    border-radius: 10px;
    padding: 8px 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.mw-m-label { font-size: 0.72rem; color: #64748b; }
.mw-m-val { font-size: 0.88rem; font-weight: 700; color: #0f172a; }

.mw-section-title {
    font-size: 0.95rem;
    font-weight: 700;
    color: #1b4332;
    margin: 14px 0 10px;
    display: flex;
    align-items: center;
    gap: 7px;
}

.mw-hourly-strip {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 6px;
}
.mw-hour-card {
    flex: 0 0 74px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 8px 6px;
    text-align: center;
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 0.8rem;
}
.mw-hour-card .mw-h-time { color: #64748b; font-weight: 600; }
.mw-hour-card .mw-h-icon { color: #2d6a4f; font-size: 1.1rem; }
.mw-hour-card .mw-h-temp { font-weight: 700; color: #0f172a; }
.mw-hour-card .mw-h-rain { font-size: 0.72rem; color: #0284c7; }

.mw-daily-list {
    display: flex;
    flex-direction: column;
    gap: 7px;
}
.mw-day-row {
    display: grid;
    grid-template-columns: 115px 34px 1fr 80px 92px;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    background: #f8fafc;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    font-size: 0.86rem;
}
.mw-day-name { font-weight: 700; color: #0f172a; }
.mw-day-icon { text-align: center; color: #2d6a4f; font-size: 1.05rem; }
.mw-day-desc { color: #475569; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mw-day-rain { color: #0284c7; font-size: 0.8rem; text-align: right; font-weight: 600; }
.mw-day-temps { text-align: right; font-weight: 700; }
.mw-t-min { color: #64748b; font-weight: 500; }
.mw-t-max { color: #0f172a; }

/* Air & Pollen */
.mw-aqi-banner {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px 18px;
    border-radius: 14px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    margin-bottom: 16px;
}
.mw-aqi-score-box {
    min-width: 68px;
    height: 68px;
    border-radius: 14px;
    background: #059669;
    color: #fff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.mw-aqi-num { font-size: 1.55rem; font-weight: 800; line-height: 1; }
.mw-aqi-unit { font-size: 0.68rem; font-weight: 700; opacity: 0.9; }
.mw-aqi-label { font-size: 1.02rem; font-weight: 700; color: #0f172a; }
.mw-aqi-advice { margin: 4px 0 0; font-size: 0.84rem; color: #334155; }

.mw-pollutants-grid, .mw-pollen-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
    gap: 10px;
}
.mw-env-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    padding: 10px 12px;
}
.mw-env-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 4px;
}
.mw-env-name { font-size: 0.82rem; font-weight: 700; color: #1e293b; }
.mw-env-badge {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 999px;
}
.mw-env-val { font-size: 1.05rem; font-weight: 800; color: #0f172a; }
.mw-env-bar {
    height: 5px;
    background: #e2e8f0;
    border-radius: 999px;
    margin-top: 6px;
    overflow: hidden;
}
.mw-env-bar > span { display: block; height: 100%; border-radius: 999px; }
.mw-pollen-note {
    margin-top: 12px;
    font-size: 0.78rem;
    color: #64748b;
}

/* Moon */
.mw-moon-stage {
    display: grid;
    grid-template-columns: 260px 1fr;
    gap: 20px;
    align-items: center;
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    color: #f8fafc;
    border-radius: 16px;
    padding: 20px;
}
.mw-moon-canvas-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}
#mwMoonCanvas {
    width: 220px;
    height: 220px;
    border-radius: 50%;
    box-shadow: 0 0 35px rgba(226, 232, 240, 0.18);
}
.mw-moon-date-badge {
    font-size: 0.78rem;
    background: rgba(255,255,255,0.12);
    padding: 4px 12px;
    border-radius: 999px;
    color: #e2e8f0;
}
.mw-moon-phase-name {
    font-size: 1.45rem;
    font-weight: 800;
    color: #fef08a;
    margin-bottom: 12px;
}
.mw-moon-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 14px;
}
.mw-moon-stat {
    background: rgba(255,255,255,0.08);
    border-radius: 10px;
    padding: 9px 12px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.mw-moon-stat span { font-size: 0.74rem; color: #cbd5e1; }
.mw-moon-stat strong { font-size: 0.95rem; color: #fff; }

.mw-moon-sim-controls {
    background: rgba(255,255,255,0.06);
    padding: 10px 12px;
    border-radius: 10px;
    font-size: 0.82rem;
}
.mw-moon-slider-row {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
}
.mw-moon-slider-row input[type="range"] { flex: 1; accent-color: #fde047; }
.mw-sim-step, .mw-sim-reset {
    background: rgba(255,255,255,0.14);
    color: #fff;
    border: none;
    padding: 4px 9px;
    border-radius: 6px;
    font-size: 0.75rem;
    cursor: pointer;
}
.mw-sim-reset { background: #2d6a4f; }

.mw-moon-cycle-strip {
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    gap: 6px;
}
.mw-cycle-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 8px 4px;
    text-align: center;
    font-size: 0.72rem;
    color: #334155;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
}
.mw-cycle-item.is-current {
    border-color: #2d6a4f;
    background: #ecfdf5;
    font-weight: 700;
}

.mw-modal-footer {
    padding: 10px 22px;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    font-size: 0.75rem;
    color: #64748b;
}

@media (max-width: 768px) {
    .mw-trigger-pill { padding: 8px 12px; border-radius: 14px; flex-wrap: wrap; }
    .mw-trigger-cta span { display: none; }
    .mw-current-hero { grid-template-columns: 1fr; }
    .mw-current-metrics { grid-template-columns: repeat(2, 1fr); }
    .mw-day-row { grid-template-columns: 88px 28px 1fr 62px 78px; font-size: 0.8rem; gap: 6px; }
    .mw-moon-stage { grid-template-columns: 1fr; text-align: center; }
    .mw-moon-cycle-strip { grid-template-columns: repeat(4, 1fr); }
}
@media (max-width: 480px) {
    .hide-mobile-xs { display: none; }
}
</style>

<script>
(function() {
    const MORATALLA_LAT = 38.1872;
    const MORATALLA_LON = -1.8906;
    const SYNODIC_MONTH = 29.53058867;
    const KNOWN_NEW_MOON_MS = Date.UTC(2000, 0, 6, 18, 14, 0);

    let mwDataCache = null;
    let mwMoonOffsetDays = 0;

    const WMO_MAP = {
        0:  ['Despejado', 'fa-sun'],
        1:  ['Mayormente despejado', 'fa-sun'],
        2:  ['Parcialmente nublado', 'fa-cloud-sun'],
        3:  ['Nublado', 'fa-cloud'],
        45: ['Niebla', 'fa-smog'],
        48: ['Niebla con escarcha', 'fa-smog'],
        51: ['Llovizna débil', 'fa-cloud-rain'],
        53: ['Llovizna moderada', 'fa-cloud-rain'],
        55: ['Llovizna intensa', 'fa-cloud-showers-heavy'],
        61: ['Lluvia débil', 'fa-cloud-rain'],
        63: ['Lluvia moderada', 'fa-cloud-showers-heavy'],
        65: ['Lluvia fuerte', 'fa-cloud-showers-heavy'],
        71: ['Nieve débil', 'fa-snowflake'],
        73: ['Nieve moderada', 'fa-snowflake'],
        75: ['Nieve fuerte', 'fa-snowflake'],
        80: ['Chubascos débiles', 'fa-cloud-sun-rain'],
        81: ['Chubascos moderados', 'fa-cloud-showers-heavy'],
        82: ['Chubascos fuertes', 'fa-cloud-showers-heavy'],
        95: ['Tormenta', 'fa-bolt'],
        96: ['Tormenta con granizo', 'fa-bolt'],
        99: ['Tormenta fuerte con granizo', 'fa-bolt']
    };

    function getWmoInfo(code, isDay) {
        const entry = WMO_MAP[code] || ['Variable', 'fa-cloud-sun'];
        let icon = entry[1];
        if (isDay === 0 && icon === 'fa-sun') icon = 'fa-moon';
        if (isDay === 0 && icon === 'fa-cloud-sun') icon = 'fa-cloud-moon';
        return { label: entry[0], icon: icon };
    }

    function windDirText(deg) {
        if (deg === null || deg === undefined) return '';
        const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO'];
        return dirs[Math.round(deg / 45) % 8];
    }

    function getMoonInfo(dateObj) {
        const diffDays = (dateObj.getTime() - KNOWN_NEW_MOON_MS) / 86400000;
        let age = diffDays % SYNODIC_MONTH;
        if (age < 0) age += SYNODIC_MONTH;
        const phase = age / SYNODIC_MONTH; // 0..1
        const illumination = Math.round((1 - Math.cos(phase * 2 * Math.PI)) / 2 * 100);

        let name = 'Luna Nueva';
        if (age < 1.85) name = 'Luna Nueva';
        else if (age < 5.53) name = 'Luna Creciente';
        else if (age < 9.22) name = 'Cuarto Creciente';
        else if (age < 12.91) name = 'Gibosa Creciente';
        else if (age < 16.61) name = 'Luna Llena';
        else if (age < 20.30) name = 'Gibosa Menguante';
        else if (age < 23.99) name = 'Cuarto Menguante';
        else if (age < 27.68) name = 'Luna Menguante';
        else name = 'Luna Nueva';

        const daysToFull = (SYNODIC_MONTH / 2 - age + SYNODIC_MONTH) % SYNODIC_MONTH;
        const daysToNew = (SYNODIC_MONTH - age) % SYNODIC_MONTH;
        const nextFull = new Date(dateObj.getTime() + daysToFull * 86400000);
        const nextNew = new Date(dateObj.getTime() + daysToNew * 86400000);

        return { phase, age, illumination, name, nextFull, nextNew };
    }

    function drawSimulatedMoon(canvas, phase, detailed) {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const w = canvas.width;
        const h = canvas.height;
        const cx = w / 2;
        const cy = h / 2;
        const r = detailed ? w * 0.36 : w * 0.42;

        ctx.clearRect(0, 0, w, h);

        if (detailed) {
            // Fondo cielo nocturno con estrellas
            const bgGrad = ctx.createRadialGradient(cx, cy, r * 0.5, cx, cy, w * 0.72);
            bgGrad.addColorStop(0, '#1e293b');
            bgGrad.addColorStop(1, '#020617');
            ctx.fillStyle = bgGrad;
            ctx.fillRect(0, 0, w, h);

            const stars = [
                [0.12, 0.18, 1.1], [0.85, 0.15, 1.4], [0.22, 0.82, 1.0],
                [0.88, 0.78, 1.2], [0.15, 0.52, 0.8], [0.76, 0.32, 0.9],
                [0.34, 0.12, 1.0], [0.65, 0.88, 1.1], [0.91, 0.48, 0.9]
            ];
            ctx.fillStyle = 'rgba(255,255,255,0.75)';
            stars.forEach(([sx, sy, sr]) => {
                ctx.beginPath();
                ctx.arc(sx * w, sy * h, sr, 0, Math.PI * 2);
                ctx.fill();
            });

            // Halo lunar suave
            const illumFactor = (1 - Math.cos(phase * 2 * Math.PI)) / 2;
            const glow = ctx.createRadialGradient(cx, cy, r * 0.9, cx, cy, r * 1.45);
            glow.addColorStop(0, `rgba(254, 249, 195, ${0.12 + illumFactor * 0.25})`);
            glow.addColorStop(1, 'rgba(254, 249, 195, 0)');
            ctx.fillStyle = glow;
            ctx.beginPath();
            ctx.arc(cx, cy, r * 1.45, 0, Math.PI * 2);
            ctx.fill();
        }

        // Disco lunar iluminado base
        ctx.save();
        ctx.beginPath();
        ctx.arc(cx, cy, r, 0, Math.PI * 2);
        ctx.clip();

        const litGrad = ctx.createRadialGradient(cx - r * 0.2, cy - r * 0.2, r * 0.1, cx, cy, r);
        litGrad.addColorStop(0, '#fefce8');
        litGrad.addColorStop(0.7, '#e2e8f0');
        litGrad.addColorStop(1, '#94a3b8');
        ctx.fillStyle = litGrad;
        ctx.fillRect(cx - r, cy - r, r * 2, r * 2);

        if (detailed) {
            // Mares lunares y cráteres simulados
            const maria = [
                [-0.25, -0.18, 0.26, 0.18, 0.2],
                [0.18, -0.22, 0.22, 0.16, -0.3],
                [0.26, 0.08, 0.19, 0.22, 0.1],
                [-0.12, 0.24, 0.20, 0.14, 0.4],
                [-0.38, 0.08, 0.13, 0.16, 0]
            ];
            ctx.fillStyle = 'rgba(100, 116, 139, 0.28)';
            maria.forEach(([mx, my, rx, ry, rot]) => {
                ctx.beginPath();
                ctx.ellipse(cx + mx * r, cy + my * r, rx * r, ry * r, rot, 0, Math.PI * 2);
                ctx.fill();
            });

            const craters = [
                [0.05, 0.52, 0.07], [-0.32, -0.42, 0.06], [0.42, -0.35, 0.05],
                [-0.48, 0.22, 0.055], [0.12, -0.05, 0.045], [0.35, 0.42, 0.06]
            ];
            craters.forEach(([kx, ky, kr]) => {
                ctx.beginPath();
                ctx.arc(cx + kx * r, cy + ky * r, kr * r, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(71, 85, 105, 0.22)';
                ctx.fill();
                ctx.strokeStyle = 'rgba(255,255,255,0.22)';
                ctx.lineWidth = 1;
                ctx.stroke();
            });
        }

        // Sombra matemática del terminador (Hemisferio Norte: creciente iluminado a la derecha)
        const angle = phase * 2 * Math.PI;
        const cosA = Math.cos(angle);
        const termRx = Math.abs(cosA) * r;
        const waxing = phase <= 0.5;

        ctx.fillStyle = detailed ? 'rgba(9, 13, 24, 0.92)' : 'rgba(15, 23, 42, 0.94)';
        ctx.beginPath();
        if (waxing) {
            // Parte oscura en el lado izquierdo
            ctx.arc(cx, cy, r + 1, Math.PI / 2, (3 * Math.PI) / 2, false);
            ctx.ellipse(cx, cy, termRx, r + 1, 0, (3 * Math.PI) / 2, Math.PI / 2, cosA < 0);
        } else {
            // Parte oscura en el lado derecho
            ctx.arc(cx, cy, r + 1, -Math.PI / 2, Math.PI / 2, false);
            ctx.ellipse(cx, cy, termRx, r + 1, 0, Math.PI / 2, -Math.PI / 2, cosA < 0);
        }
        ctx.closePath();
        ctx.fill();
        ctx.restore();
    }

    function renderMoonTab(offsetDays) {
        const targetDate = new Date(Date.now() + offsetDays * 86400000);
        const info = getMoonInfo(targetDate);

        drawSimulatedMoon(document.getElementById('mwMoonCanvas'), info.phase, true);
        document.getElementById('mwMoonPhaseName').textContent = info.name;
        document.getElementById('mwMoonIllum').textContent = info.illumination + '%';
        document.getElementById('mwMoonAge').textContent = info.age.toFixed(1).replace('.', ',') + ' días';

        const fmtShort = d => d.toLocaleDateString('es-ES', { day: 'numeric', month: 'short' });
        document.getElementById('mwNextFull').textContent = fmtShort(info.nextFull);
        document.getElementById('mwNextNew').textContent = fmtShort(info.nextNew);

        const dateStr = targetDate.toLocaleDateString('es-ES', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
        document.getElementById('mwMoonDateLabel').textContent = offsetDays === 0 ? `Hoy · ${dateStr}` : dateStr;
        document.getElementById('mwMoonOffsetText').textContent =
            offsetDays === 0 ? 'Hoy' : (offsetDays > 0 ? `+${offsetDays} días` : `${offsetDays} días`);

        const strip = document.getElementById('mwMoonCycleStrip');
        if (strip && strip.children.length === 0) {
            const phases = [
                ['Luna Nueva', 0.0],
                ['Creciente', 0.125],
                ['Cuarto Crec.', 0.25],
                ['Gibosa Crec.', 0.375],
                ['Luna Llena', 0.5],
                ['Gibosa Meng.', 0.625],
                ['Cuarto Meng.', 0.75],
                ['Menguante', 0.875]
            ];
            phases.forEach(([label, ph], idx) => {
                const item = document.createElement('div');
                const isCur = Math.abs(info.phase - ph) < 0.065 || (ph === 0 && info.phase > 0.935);
                item.className = 'mw-cycle-item' + (isCur ? ' is-current' : '');
                const c = document.createElement('canvas');
                c.width = 34;
                c.height = 34;
                drawSimulatedMoon(c, ph, false);
                const sp = document.createElement('span');
                sp.textContent = label;
                item.appendChild(c);
                item.appendChild(sp);
                strip.appendChild(item);
            });
        }
    }

    window.updateMoonSimulator = function(val) {
        mwMoonOffsetDays = val;
        const slider = document.getElementById('mwMoonOffsetRange');
        if (slider) slider.value = val;
        renderMoonTab(val);
    };

    window.shiftMoonSim = function(delta) {
        const next = Math.max(-15, Math.min(15, mwMoonOffsetDays + delta));
        window.updateMoonSimulator(next);
    };

    function getAqiMeta(eaqi) {
        if (eaqi === null || eaqi === undefined) return { label: 'Sin datos', bg: '#f1f5f9', border: '#cbd5e1', badge: '#64748b', advice: 'Datos no disponibles.' };
        if (eaqi <= 20) return { label: 'Buena', bg: '#ecfdf5', border: '#a7f3d0', badge: '#059669', advice: 'Aire limpio en Moratalla. Ideal para actividades al aire libre y senderismo.' };
        if (eaqi <= 40) return { label: 'Razonable', bg: '#f0fdf4', border: '#bbf7d0', badge: '#16a34a', advice: 'Calidad del aire favorable para toda la población.' };
        if (eaqi <= 60) return { label: 'Moderada', bg: '#fefce8', border: '#fde047', badge: '#ca8a04', advice: 'Personas muy sensibles pueden notar ligeras molestias.' };
        if (eaqi <= 80) return { label: 'Desfavorable', bg: '#fff7ed', border: '#fdba74', badge: '#ea580c', advice: 'Conviene moderar esfuerzos intensos al aire libre en grupos sensibles.' };
        return { label: 'Muy desfavorable', bg: '#fef2f2', border: '#fca5a5', badge: '#dc2626', advice: 'Se recomienda reducir la actividad física intensa en el exterior.' };
    }

    function getPollenLevel(val) {
        const v = Number(val) || 0;
        if (v < 1) return { text: 'Nulo', color: '#64748b', bg: '#f1f5f9', pct: 4 };
        if (v < 20) return { text: 'Bajo', color: '#15803d', bg: '#dcfce7', pct: 25 };
        if (v < 60) return { text: 'Moderado', color: '#a16207', bg: '#fef9c3', pct: 55 };
        if (v < 150) return { text: 'Alto', color: '#c2410c', bg: '#ffedd5', pct: 80 };
        return { text: 'Muy alto', color: '#b91c1c', bg: '#fee2e2', pct: 100 };
    }

    function renderWeatherUI(data) {
        const w = data.weather;
        const cur = w.current;
        const daily = w.daily;
        const hourly = w.hourly;

        const wmo = getWmoInfo(cur.weather_code, cur.is_day);
        document.getElementById('mwTriggerIcon').innerHTML = `<i class="fas ${wmo.icon}"></i>`;
        document.getElementById('mwTriggerTemp').textContent = `${Math.round(cur.temperature_2m)}°C`;
        document.getElementById('mwTriggerDesc').textContent = wmo.label;

        const rainProbToday = daily?.precipitation_probability_max?.[0];
        const rainChip = document.getElementById('mwTriggerRain');
        if (rainProbToday !== undefined && rainProbToday !== null) {
            rainChip.style.display = 'inline-flex';
            rainChip.querySelector('span').textContent = `${rainProbToday}%`;
        }

        // Hero modal
        document.getElementById('mwCurIcon').innerHTML = `<i class="fas ${wmo.icon}"></i>`;
        document.getElementById('mwCurTemp').textContent = `${Math.round(cur.temperature_2m)}°C`;
        document.getElementById('mwCurDesc').textContent = wmo.label;
        document.getElementById('mwCurFeels').textContent = `Sensación térmica: ${Math.round(cur.apparent_temperature)}°C`;
        document.getElementById('mwCurRain').textContent = `${(cur.precipitation ?? 0).toFixed(1)} mm`;
        document.getElementById('mwCurHum').textContent = `${cur.relative_humidity_2m}%`;
        document.getElementById('mwCurWind').textContent = `${Math.round(cur.wind_speed_10m)} km/h ${windDirText(cur.wind_direction_10m)}`;
        document.getElementById('mwCurUv').textContent = daily?.uv_index_max?.[0] !== undefined ? daily.uv_index_max[0].toFixed(1) : '--';
        document.getElementById('mwCurPres').textContent = `${Math.round(cur.pressure_msl)} hPa`;

        if (daily?.sunrise?.[0] && daily?.sunset?.[0]) {
            const sr = daily.sunrise[0].slice(11, 16);
            const ss = daily.sunset[0].slice(11, 16);
            document.getElementById('mwCurSun').textContent = `${sr} / ${ss}`;
        }

        // Próximas 24h
        const hourlyStrip = document.getElementById('mwHourlyStrip');
        hourlyStrip.innerHTML = '';
        if (hourly && hourly.time) {
            const nowIso = cur.time ? cur.time.slice(0, 13) : '';
            let startIdx = hourly.time.findIndex(t => t.slice(0, 13) >= nowIso);
            if (startIdx < 0) startIdx = 0;
            for (let i = startIdx; i < Math.min(startIdx + 24, hourly.time.length); i++) {
                const hWmo = getWmoInfo(hourly.weather_code[i], hourly.is_day[i]);
                const prob = hourly.precipitation_probability?.[i] ?? 0;
                const card = document.createElement('div');
                card.className = 'mw-hour-card';
                card.innerHTML = `
                    <span class="mw-h-time">${hourly.time[i].slice(11, 16)}</span>
                    <span class="mw-h-icon"><i class="fas ${hWmo.icon}"></i></span>
                    <span class="mw-h-temp">${Math.round(hourly.temperature_2m[i])}°</span>
                    <span class="mw-h-rain"><i class="fas fa-droplet"></i> ${prob}%</span>
                `;
                hourlyStrip.appendChild(card);
            }
        }

        // Previsión 7 días
        const dailyList = document.getElementById('mwDailyList');
        dailyList.innerHTML = '';
        if (daily && daily.time) {
            daily.time.forEach((dateStr, idx) => {
                const dObj = new Date(dateStr + 'T12:00:00');
                const dayLabel = idx === 0 ? 'Hoy' : dObj.toLocaleDateString('es-ES', { weekday: 'short', day: 'numeric', month: 'short' });
                const dWmo = getWmoInfo(daily.weather_code[idx], 1);
                const prob = daily.precipitation_probability_max?.[idx] ?? 0;
                const rainMm = daily.precipitation_sum?.[idx] ?? 0;
                const row = document.createElement('div');
                row.className = 'mw-day-row';
                row.innerHTML = `
                    <span class="mw-day-name">${dayLabel}</span>
                    <span class="mw-day-icon"><i class="fas ${dWmo.icon}"></i></span>
                    <span class="mw-day-desc">${dWmo.label}</span>
                    <span class="mw-day-rain"><i class="fas fa-droplet"></i> ${prob}% · ${rainMm.toFixed(1)}mm</span>
                    <span class="mw-day-temps"><span class="mw-t-min">${Math.round(daily.temperature_2m_min[idx])}°</span> / <span class="mw-t-max">${Math.round(daily.temperature_2m_max[idx])}°</span></span>
                `;
                dailyList.appendChild(row);
            });
        }

        document.getElementById('mwWeatherLoading').style.display = 'none';
        document.getElementById('mwWeatherError').style.display = 'none';
        document.getElementById('mwWeatherContent').style.display = 'block';

        // Aire y Polen
        renderAirUI(data.air_quality);

        if (data.updated_at) {
            const up = new Date(data.updated_at);
            document.getElementById('mwUpdatedAt').innerHTML = `<i class="fas fa-satellite-dish"></i> Actualizado: ${up.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' })} · Fuente: Open-Meteo & Copernicus CAMS`;
        }
    }

    function renderAirUI(air) {
        const loading = document.getElementById('mwAirLoading');
        const err = document.getElementById('mwAirError');
        const content = document.getElementById('mwAirContent');
        loading.style.display = 'none';

        if (!air || !air.current) {
            err.style.display = 'flex';
            content.style.display = 'none';
            return;
        }
        err.style.display = 'none';
        content.style.display = 'block';

        const c = air.current;
        const eaqi = c.european_aqi;
        const meta = getAqiMeta(eaqi);

        const aqiChip = document.getElementById('mwTriggerAqi');
        if (eaqi !== null && eaqi !== undefined) {
            aqiChip.style.display = 'inline-flex';
            aqiChip.querySelector('span').textContent = `Aire: ${meta.label}`;
        }

        const banner = document.getElementById('mwAqiBanner');
        banner.style.background = meta.bg;
        banner.style.borderColor = meta.border;
        document.querySelector('.mw-aqi-score-box').style.background = meta.badge;
        document.getElementById('mwAqiNum').textContent = eaqi ?? '--';
        document.getElementById('mwAqiLabel').textContent = `Calidad del aire: ${meta.label}`;
        document.getElementById('mwAqiAdvice').textContent = meta.advice;

        const pollutants = [
            { name: 'Partículas PM2.5', val: c.pm2_5, unit: 'µg/m³', max: 50, color: '#0ea5e9' },
            { name: 'Partículas PM10', val: c.pm10, unit: 'µg/m³', max: 80, color: '#0284c7' },
            { name: 'Ozono (O₃)', val: c.ozone, unit: 'µg/m³', max: 180, color: '#10b981' },
            { name: 'Dióxido Nitrógeno (NO₂)', val: c.nitrogen_dioxide, unit: 'µg/m³', max: 120, color: '#f59e0b' },
            { name: 'Dióxido Azufre (SO₂)', val: c.sulphur_dioxide, unit: 'µg/m³', max: 100, color: '#8b5cf6' },
            { name: 'Polvo en suspensión', val: c.dust, unit: 'µg/m³', max: 100, color: '#d97706' }
        ];

        const pGrid = document.getElementById('mwPollutantsGrid');
        pGrid.innerHTML = '';
        pollutants.forEach(p => {
            const v = p.val ?? 0;
            const pct = Math.min(100, Math.max(4, Math.round((v / p.max) * 100)));
            const card = document.createElement('div');
            card.className = 'mw-env-card';
            card.innerHTML = `
                <div class="mw-env-top"><span class="mw-env-name">${p.name}</span></div>
                <div class="mw-env-val">${v.toFixed(1)} <small style="font-weight:500;color:#64748b;font-size:0.75rem;">${p.unit}</small></div>
                <div class="mw-env-bar"><span style="width:${pct}%;background:${p.color};"></span></div>
            `;
            pGrid.appendChild(card);
        });

        const pollens = [
            { name: 'Olivo', val: c.olive_pollen },
            { name: 'Gramíneas', val: c.grass_pollen },
            { name: 'Abedul', val: c.birch_pollen },
            { name: 'Aliso', val: c.alder_pollen },
            { name: 'Artemisa', val: c.mugwort_pollen },
            { name: 'Ambrosía', val: c.ragweed_pollen }
        ];

        const polGrid = document.getElementById('mwPollenGrid');
        polGrid.innerHTML = '';
        pollens.forEach(pol => {
            const v = pol.val ?? 0;
            const lvl = getPollenLevel(v);
            const card = document.createElement('div');
            card.className = 'mw-env-card';
            card.innerHTML = `
                <div class="mw-env-top">
                    <span class="mw-env-name">${pol.name}</span>
                    <span class="mw-env-badge" style="color:${lvl.color};background:${lvl.bg};">${lvl.text}</span>
                </div>
                <div class="mw-env-val">${Math.round(v)} <small style="font-weight:500;color:#64748b;font-size:0.75rem;">gr/m³</small></div>
                <div class="mw-env-bar"><span style="width:${lvl.pct}%;background:${lvl.color};"></span></div>
            `;
            polGrid.appendChild(card);
        });
    }

    async function fetchDirectFromBrowser() {
        const wUrl = `https://api.open-meteo.com/v1/forecast?latitude=${MORATALLA_LAT}&longitude=${MORATALLA_LON}&current=temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,rain,weather_code,cloud_cover,pressure_msl,wind_speed_10m,wind_direction_10m&hourly=temperature_2m,precipitation_probability,precipitation,weather_code,is_day&daily=weather_code,temperature_2m_max,temperature_2m_min,sunrise,sunset,uv_index_max,precipitation_sum,precipitation_probability_max,wind_speed_10m_max&timezone=Europe%2FMadrid&forecast_days=7`;
        const aUrl = `https://air-quality-api.open-meteo.com/v1/air-quality?latitude=${MORATALLA_LAT}&longitude=${MORATALLA_LON}&current=european_aqi,pm10,pm2_5,carbon_monoxide,nitrogen_dioxide,sulphur_dioxide,ozone,dust,alder_pollen,birch_pollen,grass_pollen,mugwort_pollen,olive_pollen,ragweed_pollen&timezone=Europe%2FMadrid`;
        const [wRes, aRes] = await Promise.all([fetch(wUrl), fetch(aUrl).catch(() => null)]);
        if (!wRes.ok) throw new Error('Open-Meteo HTTP ' + wRes.status);
        const weather = await wRes.json();
        const air_quality = (aRes && aRes.ok) ? await aRes.json() : null;
        return { ok: true, updated_at: new Date().toISOString(), weather, air_quality };
    }

    window.loadMoratallaWeatherData = async function(forceRefresh) {
        const refreshIcon = document.querySelector('#mwRefreshBtn i');
        if (refreshIcon) refreshIcon.classList.add('fa-spin');

        try {
            let payload = null;
            if (!forceRefresh && mwDataCache) {
                payload = mwDataCache;
            } else {
                try {
                    const res = await fetch('api_weather.php' + (forceRefresh ? '?t=' + Date.now() : ''));
                    if (res.ok) {
                        const json = await res.json();
                        if (json && json.ok) payload = json;
                    }
                } catch (e) {}

                if (!payload) {
                    payload = await fetchDirectFromBrowser();
                }
                mwDataCache = payload;
            }
            renderWeatherUI(payload);
        } catch (err) {
            document.getElementById('mwWeatherLoading').style.display = 'none';
            document.getElementById('mwWeatherError').style.display = 'flex';
            document.getElementById('mwAirLoading').style.display = 'none';
            document.getElementById('mwAirError').style.display = 'flex';
            document.getElementById('mwTriggerDesc').textContent = 'Consultar tiempo, polen y luna';
        } finally {
            if (refreshIcon) refreshIcon.classList.remove('fa-spin');
        }
    };

    window.openMoratallaWeatherModal = function() {
        const modal = document.getElementById('moratallaWeatherModal');
        if (!modal) return;
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        renderMoonTab(mwMoonOffsetDays);
        if (!mwDataCache) {
            window.loadMoratallaWeatherData(false);
        }
    };

    window.closeMoratallaWeatherModal = function() {
        const modal = document.getElementById('moratallaWeatherModal');
        if (!modal) return;
        modal.style.display = 'none';
        document.body.style.overflow = '';
    };

    window.switchMwTab = function(tabName, btnEl) {
        document.querySelectorAll('.mw-tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.mw-tab-pane').forEach(p => p.classList.remove('active'));
        if (btnEl) btnEl.classList.add('active');
        const pane = document.getElementById('mw-pane-' + tabName);
        if (pane) pane.classList.add('active');
        if (tabName === 'moon') {
            renderMoonTab(mwMoonOffsetDays);
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        const todayMoon = getMoonInfo(new Date());
        drawSimulatedMoon(document.getElementById('mwMiniMoonCanvas'), todayMoon.phase, false);
        const moonBtn = document.getElementById('mwTriggerMoon');
        if (moonBtn) moonBtn.title = `Fase lunar: ${todayMoon.name} (${todayMoon.illumination}%)`;

        const modal = document.getElementById('moratallaWeatherModal');
        if (modal) {
            modal.addEventListener('click', window.closeMoratallaWeatherModal);
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                window.closeMoratallaWeatherModal();
            }
        });

        // Cargar resumen discreto en segundo plano
        window.loadMoratallaWeatherData(false);
    });
})();
</script>
