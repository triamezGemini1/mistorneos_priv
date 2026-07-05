<?php
/**
 * Pantalla standalone de ruleta / premiaciones (estilo cronómetro).
 *
 * @var array $torneo
 * @var int $torneo_id
 * @var int $sorteo_id
 * @var array $sorteos
 * @var array|null $sorteo_activo
 * @var list<array> $premios
 * @var list<array> $ganadores
 * @var int $total_elegibles
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../lib/app_helpers.php';

$torneo = $torneo ?? ['id' => 0, 'nombre' => 'Torneo'];
$torneo_id = (int) ($torneo_id ?? ($torneo['id'] ?? 0));
$sorteo_id = (int) ($sorteo_id ?? 0);
$premios = $premios ?? [];
$ganadores = $ganadores ?? [];
$total_elegibles = (int) ($total_elegibles ?? 0);
$sorteos = $sorteos ?? [];
$pool_codigos = $pool_codigos ?? [];
$premio_activo_id = (int) ($premio_activo_id ?? 0);
$abrir_config = ! empty($abrir_config);
$premios_pendientes = $premios_pendientes ?? [];
$premios_pendientes_mensaje = (string) ($premios_pendientes_mensaje ?? '');

$orgLogo = null;
$orgNombre = '';
if (! empty($torneo['organizacion_logo'])) {
    require_once __DIR__ . '/../../lib/app_helpers.php';
    $orgLogo = AppHelpers::imageUrl($torneo['organizacion_logo']);
    $orgNombre = (string) ($torneo['organizacion_nombre'] ?? '');
} elseif (! empty($torneo['club_responsable'])) {
    try {
        require_once __DIR__ . '/../../lib/app_helpers.php';
        $stOrg = DB::pdo()->prepare('SELECT nombre, logo FROM organizaciones WHERE id = ? LIMIT 1');
        $stOrg->execute([(int) $torneo['club_responsable']]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        if ($org) {
            $orgNombre = (string) ($org['nombre'] ?? '');
            if (! empty($org['logo'])) {
                $orgLogo = AppHelpers::imageUrl($org['logo']);
            }
        }
    } catch (Throwable $e) {
        // silencioso
    }
}

$csrf = CSRF::token();
$apiUrl = $api_url ?? 'index.php?page=torneo_gestion';
$titulo = htmlspecialchars((string) ($torneo['nombre'] ?? 'Premiaciones'), ENT_QUOTES, 'UTF-8');
$fechaTorneo = ! empty($torneo['fechator']) ? date('d/m/Y', strtotime((string) $torneo['fechator'])) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Premiaciones — <?= $titulo ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; overflow: hidden; }
        body {
            font-family: 'Outfit', system-ui, sans-serif;
            background:
                radial-gradient(ellipse 80% 60% at 50% -10%, rgba(251, 191, 36, 0.25), transparent),
                radial-gradient(ellipse 60% 50% at 100% 100%, rgba(168, 85, 247, 0.2), transparent),
                linear-gradient(160deg, #0c0a1d 0%, #1a1033 45%, #2d0f3a 100%);
            color: #fff;
        }

        .premio-shell {
            display: grid;
            grid-template-rows: auto 1fr auto;
            height: 100vh;
            padding: 1rem 1.25rem 1.25rem;
            gap: 1rem;
        }

        .premio-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.75rem 1.25rem;
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 1rem;
            backdrop-filter: blur(12px);
        }
        .premio-header__brand {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            min-width: 0;
        }
        .premio-header__logo {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            object-fit: contain;
            background: rgba(255,255,255,0.95);
            padding: 4px;
            flex-shrink: 0;
        }
        .premio-header__logo--placeholder {
            display: grid;
            place-items: center;
            font-size: 1.4rem;
            color: #fbbf24;
        }
        .premio-header__title {
            font-size: clamp(1rem, 2.5vw, 1.35rem);
            font-weight: 800;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .premio-header__meta {
            font-size: 0.8rem;
            opacity: 0.75;
            margin-top: 0.15rem;
        }
        .premio-header__actions {
            display: flex;
            gap: 0.5rem;
            flex-shrink: 0;
        }
        .btn-ghost {
            border: 1px solid rgba(255,255,255,0.25);
            background: rgba(255,255,255,0.08);
            color: #fff;
            border-radius: 10px;
            padding: 0.5rem 0.85rem;
            font-family: inherit;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: background 0.15s, transform 0.1s;
        }
        .btn-ghost:hover { background: rgba(255,255,255,0.15); }
        .btn-ghost:active { transform: scale(0.97); }

        .premio-main {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(280px, 340px);
            gap: 1.25rem;
            min-height: 0;
        }
        @media (max-width: 960px) {
            .premio-main { grid-template-columns: 1fr; grid-template-rows: 1fr auto; }
            html, body { overflow: auto; }
            .premio-shell { height: auto; min-height: 100vh; overflow: visible; }
        }

        /* Ruleta / tambor */
        .ruleta-zone {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1.25rem;
            min-height: 0;
            position: relative;
        }
        .ruleta-frame {
            position: relative;
            width: min(100%, 520px);
            aspect-ratio: 1;
            max-height: min(62vh, 520px);
        }
        .ruleta-glow {
            position: absolute;
            inset: -8%;
            border-radius: 50%;
            background: conic-gradient(from 0deg, #fbbf24, #f97316, #a855f7, #ec4899, #fbbf24);
            animation: spinGlow 8s linear infinite;
            opacity: 0.45;
            filter: blur(28px);
        }
        @keyframes spinGlow { to { transform: rotate(360deg); } }

        .ruleta-disc {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            background: linear-gradient(145deg, #1e1b4b, #312e81);
            border: 6px solid rgba(251, 191, 36, 0.85);
            box-shadow:
                0 0 0 4px rgba(251, 191, 36, 0.2),
                0 30px 60px rgba(0,0,0,0.5),
                inset 0 0 40px rgba(0,0,0,0.4);
            overflow: hidden;
        }
        .ruleta-pointer {
            position: absolute;
            top: -4px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 5;
            width: 0;
            height: 0;
            border-left: 16px solid transparent;
            border-right: 16px solid transparent;
            border-top: 28px solid #fbbf24;
            filter: drop-shadow(0 4px 8px rgba(0,0,0,0.5));
        }

        .drum-window {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 58%;
            height: 58%;
            border-radius: 50%;
            background: radial-gradient(circle at 50% 30%, #0f172a, #020617);
            border: 3px solid rgba(251, 191, 36, 0.5);
            overflow: hidden;
            box-shadow: inset 0 8px 30px rgba(0,0,0,0.8);
        }
        .drum-highlight {
            position: absolute;
            left: 0;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            height: 72px;
            background: linear-gradient(90deg, transparent, rgba(251,191,36,0.15), transparent);
            border-top: 2px solid rgba(251,191,36,0.6);
            border-bottom: 2px solid rgba(251,191,36,0.6);
            pointer-events: none;
            z-index: 2;
        }
        .drum-track {
            position: absolute;
            left: 0;
            right: 0;
            top: 0;
            will-change: transform;
        }
        .drum-item {
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: clamp(1.6rem, 5vw, 2.4rem);
            font-weight: 900;
            letter-spacing: 0.06em;
            color: rgba(255,255,255,0.35);
            transition: color 0.1s;
        }
        .drum-item.is-center {
            color: #fbbf24;
            text-shadow: 0 0 20px rgba(251,191,36,0.8);
            font-size: clamp(1.9rem, 6vw, 2.8rem);
        }

        .ruleta-center-badge {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 22%;
            height: 22%;
            border-radius: 50%;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            display: grid;
            place-items: center;
            font-size: 1.5rem;
            color: #1e1b4b;
            z-index: 4;
            box-shadow: 0 4px 20px rgba(251,191,36,0.5);
        }

        .btn-girar {
            border: none;
            border-radius: 999px;
            padding: 1rem 2.5rem;
            font-family: inherit;
            font-size: 1.15rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            cursor: pointer;
            background: linear-gradient(135deg, #fbbf24 0%, #f97316 100%);
            color: #1e1b4b;
            box-shadow: 0 8px 30px rgba(249, 115, 22, 0.45);
            transition: transform 0.15s, box-shadow 0.15s, opacity 0.15s;
        }
        .btn-girar:hover:not(:disabled) {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 12px 40px rgba(249, 115, 22, 0.55);
        }
        .btn-girar:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }
        .ruleta-status {
            font-size: 0.95rem;
            opacity: 0.8;
            text-align: center;
            min-height: 1.4em;
        }

        /* Panel premio */
        .premio-panel {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            min-height: 0;
            overflow: hidden;
        }
        .premio-card {
            flex: 1;
            background: rgba(255,255,255,0.07);
            border: 1px solid rgba(255,255,255,0.14);
            border-radius: 1.25rem;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            min-height: 0;
            overflow: auto;
        }
        .premio-card__label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            opacity: 0.65;
            font-weight: 700;
        }
        .premio-select {
            width: 100%;
            padding: 0.65rem 0.85rem;
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.2);
            background: rgba(0,0,0,0.35);
            color: #fff;
            font-family: inherit;
            font-size: 0.95rem;
        }
        .premio-select option { color: #111; }
        .premio-card__img-wrap {
            flex: 1;
            min-height: 140px;
            border-radius: 1rem;
            overflow: hidden;
            background: rgba(0,0,0,0.35);
            display: grid;
            place-items: center;
            border: 1px dashed rgba(255,255,255,0.2);
        }
        .premio-card__img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .premio-card__img-placeholder {
            text-align: center;
            opacity: 0.5;
            padding: 1rem;
        }
        .premio-card__desc {
            font-size: clamp(1.1rem, 2.5vw, 1.45rem);
            font-weight: 800;
            line-height: 1.25;
        }
        .premio-stats {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .stat-pill {
            font-size: 0.78rem;
            padding: 0.35rem 0.65rem;
            border-radius: 999px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.15);
        }

        /* Overlay ganador */
        .winner-overlay {
            position: fixed;
            inset: 0;
            z-index: 100;
            background: rgba(0,0,0,0.82);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .winner-overlay.is-visible { display: flex; flex-direction: column; }
        .winner-announce {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1rem;
            max-width: 820px;
            width: 100%;
        }
        .winner-card {
            max-width: 820px;
            width: 100%;
            background: linear-gradient(160deg, #1e1b4b, #312e81);
            border: 2px solid rgba(251,191,36,0.7);
            border-radius: 1.5rem;
            padding: 2rem;
            text-align: center;
            animation: popIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 40px 80px rgba(0,0,0,0.6);
        }
        @keyframes popIn {
            from { opacity: 0; transform: scale(0.85); }
            to { opacity: 1; transform: scale(1); }
        }
        .winner-card__badge {
            display: inline-block;
            background: linear-gradient(135deg, #fbbf24, #f97316);
            color: #1e1b4b;
            font-weight: 800;
            font-size: 0.85rem;
            padding: 0.35rem 1rem;
            border-radius: 999px;
            margin-bottom: 1rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }
        .winner-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin: 1.25rem 0 0;
            text-align: center;
            align-items: start;
        }
        @media (max-width: 560px) { .winner-grid { grid-template-columns: 1fr; } }
        .winner-showcase__label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            opacity: 0.65;
            margin-bottom: 0.5rem;
            font-weight: 700;
        }
        .winner-photo-frame {
            width: 100%;
            max-width: 200px;
            aspect-ratio: 1;
            margin: 0 auto 0.85rem;
            border-radius: 1rem;
            overflow: hidden;
            border: 3px solid rgba(251, 191, 36, 0.85);
            background: rgba(0, 0, 0, 0.35);
            display: grid;
            place-items: center;
            position: relative;
        }
        .winner-photo-frame--round { border-radius: 50%; max-width: 160px; }
        .winner-photo-frame--prize { max-width: 220px; aspect-ratio: 4/3; }
        .winner-photo-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .winner-photo-frame--prize img { object-fit: contain; padding: 0.35rem; background: rgba(0,0,0,0.25); }
        .winner-photo-placeholder {
            display: grid;
            place-items: center;
            width: 100%;
            height: 100%;
            color: rgba(255,255,255,0.45);
            font-size: 2.5rem;
        }
        .winner-photo-placeholder.hidden { display: none; }
        .winner-avatar {
            display: none;
        }
        .winner-code {
            font-size: 2.5rem;
            font-weight: 900;
            color: #fbbf24;
            line-height: 1;
        }
        .winner-name {
            font-size: 1.35rem;
            font-weight: 700;
            margin-top: 0.35rem;
        }
        .winner-club { opacity: 0.7; font-size: 0.9rem; margin-top: 0.25rem; }
        .winner-prize-img { display: none; }
        .winner-prize-name {
            font-size: 1.15rem;
            font-weight: 700;
            margin-top: 0.35rem;
            line-height: 1.3;
        }
        .premios-restantes-msg {
            width: 100%;
            text-align: center;
            padding: 0.85rem 1.25rem;
            border-radius: 1rem;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(251, 191, 36, 0.45);
            font-size: clamp(0.9rem, 2.2vw, 1.05rem);
            line-height: 1.45;
            color: #fef3c7;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.35);
        }
        .premios-restantes-msg strong { color: #fbbf24; }
        .premios-restantes-bar {
            margin-top: 0.5rem;
            padding: 0.75rem 1rem;
            border-radius: 0.85rem;
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(251, 191, 36, 0.35);
            font-size: 0.92rem;
            line-height: 1.45;
            color: #fde68a;
            text-align: center;
        }
        .premios-restantes-bar--empty {
            border-color: rgba(255,255,255,0.15);
            color: rgba(255,255,255,0.75);
        }
        .btn-close-winner {
            margin-top: 1.25rem;
            padding: 0.75rem 2rem;
            border: none;
            border-radius: 999px;
            background: #fbbf24;
            color: #1e1b4b;
            font-family: inherit;
            font-weight: 800;
            cursor: pointer;
            font-size: 1rem;
        }

        /* Drawer admin */
        .admin-drawer {
            position: fixed;
            top: 0;
            right: 0;
            width: min(400px, 92vw);
            height: 100%;
            background: #111827;
            border-left: 1px solid rgba(255,255,255,0.12);
            z-index: 50;
            transform: translateX(100%);
            transition: transform 0.3s ease;
            overflow-y: auto;
            padding: 1.25rem;
        }
        .admin-drawer.is-open { transform: translateX(0); }
        .admin-drawer h3 { font-size: 1.1rem; margin-bottom: 1rem; }
        .admin-field { margin-bottom: 0.85rem; }
        .admin-field label {
            display: block;
            font-size: 0.78rem;
            opacity: 0.75;
            margin-bottom: 0.3rem;
        }
        .admin-field input, .admin-field select {
            width: 100%;
            padding: 0.55rem 0.75rem;
            border-radius: 8px;
            border: 1px solid rgba(255,255,255,0.2);
            background: rgba(0,0,0,0.4);
            color: #fff;
            font-family: inherit;
        }
        .admin-field input[type=file] { font-size: 0.8rem; }
        .btn-admin {
            width: 100%;
            padding: 0.65rem;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-weight: 700;
            cursor: pointer;
            margin-top: 0.35rem;
        }
        .btn-admin--gold { background: #fbbf24; color: #1e1b4b; }
        .btn-admin--muted { background: rgba(255,255,255,0.12); color: #fff; }
        .ganadores-list { margin-top: 1rem; }
        .ganador-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            font-size: 0.85rem;
        }
        .ganador-row__code {
            font-weight: 800;
            color: #fbbf24;
            min-width: 3rem;
        }

        #confetti-canvas {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 99;
        }
    </style>
</head>
<body>
<canvas id="confetti-canvas"></canvas>

<div class="premio-shell">
    <header class="premio-header">
        <div class="premio-header__brand">
            <?php if ($orgLogo): ?>
                <img src="<?= htmlspecialchars($orgLogo, ENT_QUOTES, 'UTF-8') ?>" alt="" class="premio-header__logo">
            <?php else: ?>
                <div class="premio-header__logo premio-header__logo--placeholder"><i class="fas fa-trophy"></i></div>
            <?php endif; ?>
            <div>
                <div class="premio-header__title"><?= $titulo ?></div>
                <div class="premio-header__meta">
                    <?php if ($fechaTorneo): ?><i class="fas fa-calendar-alt"></i> <?= htmlspecialchars($fechaTorneo) ?> · <?php endif; ?>
                    Premiaciones en vivo
                    <?php if ($orgNombre): ?> · <?= htmlspecialchars($orgNombre) ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="premio-header__actions">
            <button type="button" class="btn-ghost" id="btnAdmin" title="Configurar premios"><i class="fas fa-cog"></i> Configurar</button>
            <button type="button" class="btn-ghost" onclick="window.close()" title="Cerrar ventana"><i class="fas fa-times"></i></button>
        </div>
    </header>

    <main class="premio-main">
        <section class="ruleta-zone">
            <div class="ruleta-frame" id="ruletaFrame">
                <div class="ruleta-glow"></div>
                <div class="ruleta-pointer"></div>
                <div class="ruleta-disc">
                    <div class="drum-window">
                        <div class="drum-highlight"></div>
                        <div class="drum-track" id="drumTrack"></div>
                    </div>
                    <div class="ruleta-center-badge"><i class="fas fa-star"></i></div>
                </div>
            </div>
            <p class="ruleta-status" id="ruletaStatus">Seleccione un premio y pulse «Girar ruleta»</p>
            <button type="button" class="btn-girar" id="btnGirar" disabled><i class="fas fa-dharmachakra"></i> Girar ruleta</button>
            <div class="premios-restantes-bar <?= $premios_pendientes === [] ? 'premios-restantes-bar--empty' : '' ?>" id="premiosRestantesBar">
                <?= htmlspecialchars($premios_pendientes_mensaje, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </section>

        <aside class="premio-panel">
            <div class="premio-card">
                <div class="premio-card__label">Premio en juego</div>
                <select class="premio-select" id="selPremio">
                    <option value="">— Seleccione premio —</option>
                    <?php foreach ($premios as $p): ?>
                        <?php
                        $pid = (int) ($p['id'] ?? 0);
                        $yaSorteado = ! empty($p['ganador_id']);
                        $imgUrl = ! empty($p['imagen']) ? AppHelpers::imageUrl($p['imagen']) : '';
                        ?>
                        <option value="<?= $pid ?>"
                                data-desc="<?= htmlspecialchars((string) ($p['descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                data-img="<?= htmlspecialchars((string) $imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                                data-sorteado="<?= $yaSorteado ? '1' : '0' ?>"
                                <?= $yaSorteado ? 'data-ganador-codigo="' . (int) ($p['ganador_usuario_id'] ?? 0) . '"' : '' ?>
                                <?= ($premio_activo_id > 0 && $pid === $premio_activo_id) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) ($p['descripcion'] ?? 'Premio'), ENT_QUOTES, 'UTF-8') ?>
                            <?= $yaSorteado ? ' ✓' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="premio-card__img-wrap" id="premioImgWrap">
                    <div class="premio-card__img-placeholder" id="premioPlaceholder">
                        <i class="fas fa-gift fa-3x"></i>
                        <p style="margin-top:0.5rem">Imagen del regalo</p>
                    </div>
                    <img src="" alt="" class="premio-card__img" id="premioImg" style="display:none">
                </div>
                <div class="premio-card__desc" id="premioDesc">—</div>
                <div class="premio-stats">
                    <span class="stat-pill"><i class="fas fa-users"></i> <span id="statElegibles"><?= $total_elegibles ?></span> elegibles</span>
                    <span class="stat-pill"><i class="fas fa-gift"></i> <?= count($premios) ?> premios</span>
                    <span class="stat-pill"><i class="fas fa-trophy"></i> <?= count($ganadores) ?> ganadores</span>
                </div>
            </div>
        </aside>
    </main>
</div>

<!-- Overlay ganador -->
<div class="winner-overlay" id="winnerOverlay">
    <div class="winner-announce">
        <div class="winner-card">
            <div class="winner-card__badge"><i class="fas fa-crown"></i> ¡Tenemos ganador!</div>
            <div class="winner-grid">
                <div class="winner-showcase__player">
                    <div class="winner-showcase__label">Ganador</div>
                    <div class="winner-photo-frame winner-photo-frame--round">
                        <img src="" alt="Foto del ganador" class="winner-avatar" id="winnerAvatar">
                        <div class="winner-photo-placeholder" id="winnerAvatarPh"><i class="fas fa-user"></i></div>
                    </div>
                    <div class="winner-code" id="winnerCode">—</div>
                    <div class="winner-name" id="winnerName">—</div>
                    <div class="winner-club" id="winnerClub"></div>
                </div>
                <div class="winner-showcase__prize">
                    <div class="winner-showcase__label">Premio</div>
                    <div class="winner-photo-frame winner-photo-frame--prize">
                        <img src="" alt="Foto del premio" class="winner-prize-img" id="winnerPrizeImg">
                        <div class="winner-photo-placeholder" id="winnerPrizePh"><i class="fas fa-gift"></i></div>
                    </div>
                    <div class="winner-prize-name" id="winnerPrizeName">—</div>
                </div>
            </div>
            <button type="button" class="btn-close-winner" id="btnCloseWinner">Continuar</button>
        </div>
        <div class="premios-restantes-msg" id="premiosRestantesMsg">
            <?= htmlspecialchars($premios_pendientes_mensaje, ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>
</div>

<!-- Drawer configuración -->
<aside class="admin-drawer" id="adminDrawer">
    <h3><i class="fas fa-sliders-h"></i> Configuración de premiaciones</h3>

    <form method="post" action="<?= htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8') ?>" enctype="multipart/form-data" id="formNuevoSorteo">
        <input type="hidden" name="action" value="sorteos_crear">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="torneo_id" value="<?= $torneo_id ?>">
        <button type="submit" class="btn-admin btn-admin--muted">+ Nuevo sorteo</button>
    </form>

    <?php if ($sorteo_id > 0): ?>
    <form method="post" action="<?= htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8') ?>" enctype="multipart/form-data" style="margin-top:1rem">
        <input type="hidden" name="action" value="sorteos_premio_guardar">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="torneo_id" value="<?= $torneo_id ?>">
        <input type="hidden" name="sorteo_id" value="<?= $sorteo_id ?>">
        <div class="admin-field">
            <label>Descripción del premio / regalo</label>
            <input type="text" name="descripcion" required maxlength="500" placeholder="Ej. Tablet Samsung">
        </div>
        <div class="admin-field">
            <label>Foto del regalo</label>
            <input type="file" name="imagen" accept="image/jpeg,image/png,image/gif,image/webp">
        </div>
        <button type="submit" class="btn-admin btn-admin--gold">Agregar premio</button>
    </form>

    <div class="ganadores-list">
        <div class="premio-card__label" style="margin-bottom:0.5rem">Ganadores registrados</div>
        <?php if ($ganadores === []): ?>
            <p style="opacity:0.6;font-size:0.85rem">Aún no hay ganadores.</p>
        <?php else: ?>
            <?php foreach ($ganadores as $g): ?>
                <div class="ganador-row">
                    <span class="ganador-row__code">#<?= (int) ($g['codigo'] ?? 0) ?></span>
                    <span><?= htmlspecialchars((string) ($g['ganador_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    <span style="opacity:0.6;margin-left:auto;font-size:0.75rem"><?= htmlspecialchars((string) ($g['premio_descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php else: ?>
        <p style="opacity:0.7;font-size:0.9rem;margin-top:1rem">Cree un sorteo para agregar premios.</p>
    <?php endif; ?>

    <button type="button" class="btn-admin btn-admin--muted" style="margin-top:1.5rem" id="btnCloseAdmin">Cerrar panel</button>
</aside>

<script>
(function () {
    const TORNEO_ID = <?= (int) $torneo_id ?>;
    const SORTEO_ID = <?= (int) $sorteo_id ?>;
    const POOL_CODES = <?= json_encode(array_values($pool_codigos), JSON_UNESCAPED_UNICODE) ?>;
    const API_URL = <?= json_encode($apiUrl, JSON_UNESCAPED_SLASHES) ?>;
    const CSRF = <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>;

    const ITEM_H = 72;
    const selPremio = document.getElementById('selPremio');
    const btnGirar = document.getElementById('btnGirar');
    const drumTrack = document.getElementById('drumTrack');
    const ruletaStatus = document.getElementById('ruletaStatus');
    const premioDesc = document.getElementById('premioDesc');
    const premioImg = document.getElementById('premioImg');
    const premioPlaceholder = document.getElementById('premioPlaceholder');
    const statElegibles = document.getElementById('statElegibles');

    let spinning = false;
    let poolCodes = POOL_CODES.slice();
    let drumOffset = 0;

    function buildDrum(codes, highlightCode) {
        drumTrack.innerHTML = '';
        if (!codes.length) {
            for (let i = 0; i < 12; i++) {
                const el = document.createElement('div');
                el.className = 'drum-item' + (i === 6 ? ' is-center' : '');
                el.textContent = '—';
                drumTrack.appendChild(el);
            }
            drumTrack.style.transform = 'translateY(-' + (6 * ITEM_H) + 'px)';
            return;
        }
        const repeat = 8;
        const extended = [];
        for (let r = 0; r < repeat; r++) {
            codes.forEach(c => extended.push(c));
        }
        extended.forEach((code, idx) => {
            const el = document.createElement('div');
            el.className = 'drum-item';
            el.dataset.code = String(code);
            el.textContent = String(code);
            if (highlightCode && code === highlightCode && idx % codes.length === codes.indexOf(highlightCode)) {
                el.classList.add('is-center');
            }
            drumTrack.appendChild(el);
        });
        drumTrack.style.transform = 'translateY(0px)';
    }

    function updatePremioUI() {
        const opt = selPremio.options[selPremio.selectedIndex];
        if (!opt || !opt.value) {
            premioDesc.textContent = '—';
            premioImg.style.display = 'none';
            premioPlaceholder.style.display = 'block';
            btnGirar.disabled = true;
            ruletaStatus.textContent = 'Seleccione un premio';
            buildDrum([]);
            return;
        }
        premioDesc.textContent = opt.dataset.desc || opt.textContent;
        const img = opt.dataset.img || '';
        if (img) {
            premioImg.src = img;
            premioImg.style.display = 'block';
            premioPlaceholder.style.display = 'none';
        } else {
            premioImg.style.display = 'none';
            premioPlaceholder.style.display = 'block';
        }
        const sorteado = opt.dataset.sorteado === '1';
        btnGirar.disabled = spinning || !SORTEO_ID || !opt.value;
        ruletaStatus.textContent = sorteado
            ? 'Premio ya sorteado — pulse «Girar ruleta» para ver de nuevo el ganador'
            : (SORTEO_ID <= 0 ? 'Configure un sorteo primero' : 'Listo para sortear');
        if (sorteado && opt.dataset.ganadorCodigo) {
            buildDrum([parseInt(opt.dataset.ganadorCodigo, 10)], parseInt(opt.dataset.ganadorCodigo, 10));
        }
    }

    selPremio.addEventListener('change', updatePremioUI);
    updatePremioUI();

    if (POOL_CODES.length && SORTEO_ID > 0) {
        buildDrum(POOL_CODES);
    }

    if (SORTEO_ID <= 0 || <?= $abrir_config ? 'true' : 'false' ?>) {
        document.getElementById('adminDrawer').classList.add('is-open');
        ruletaStatus.textContent = SORTEO_ID <= 0
            ? 'Cree un sorteo desde Configurar para comenzar'
            : 'Agregue al menos un premio en Configurar';
    }

    async function fetchEjecutar(premioId) {
        const body = new FormData();
        body.append('action', 'sorteos_ejecutar');
        body.append('csrf_token', CSRF);
        body.append('torneo_id', String(TORNEO_ID));
        body.append('sorteo_id', String(SORTEO_ID));
        body.append('premio_id', String(premioId));
        const res = await fetch(API_URL, { method: 'POST', body, credentials: 'same-origin' });
        return res.json();
    }

    function easeOutCubic(t) { return 1 - Math.pow(1 - t, 3); }

    function animateDrumToWinner(codes, winnerCode, durationMs) {
        return new Promise(resolve => {
            if (!codes.length) { resolve(); return; }
            const winIdx = codes.indexOf(winnerCode);
            const baseIdx = winIdx >= 0 ? winIdx : 0;
            const cycles = 5;
            const totalItems = codes.length;
            const targetItemIndex = cycles * totalItems + baseIdx;
            const targetY = targetItemIndex * ITEM_H;
            const startY = 0;
            const start = performance.now();

            function frame(now) {
                const t = Math.min(1, (now - start) / durationMs);
                const eased = easeOutCubic(t);
                const y = startY + (targetY - startY) * eased;
                drumTrack.style.transform = 'translateY(-' + y + 'px)';

                const items = drumTrack.querySelectorAll('.drum-item');
                items.forEach(it => it.classList.remove('is-center'));
                const centerIdx = Math.round(y / ITEM_H);
                if (items[centerIdx]) items[centerIdx].classList.add('is-center');

                if (t < 1) {
                    requestAnimationFrame(frame);
                } else {
                    resolve();
                }
            }
            buildDrum(codes);
            requestAnimationFrame(frame);
        });
    }

    function updatePremiosRestantes(msg, total) {
        const bar = document.getElementById('premiosRestantesBar');
        const overlayMsg = document.getElementById('premiosRestantesMsg');
        const text = msg || '¡Todos los premios de este torneo han sido sorteados!';
        if (bar) {
            bar.textContent = text;
            bar.classList.toggle('premios-restantes-bar--empty', !total);
        }
        if (overlayMsg) overlayMsg.textContent = text;
    }

    function setShowcasePhoto(imgEl, phEl, url) {
        if (url) {
            imgEl.src = url;
            imgEl.style.display = 'block';
            phEl.classList.add('hidden');
        } else {
            imgEl.removeAttribute('src');
            imgEl.style.display = 'none';
            phEl.classList.remove('hidden');
        }
    }

    function showWinner(data) {
        const g = data.ganador || {};
        const p = data.premio || {};
        document.getElementById('winnerCode').textContent = '#' + (g.codigo || g.usuario_id || '—');
        document.getElementById('winnerName').textContent = g.nombre || '—';
        document.getElementById('winnerClub').textContent = g.club_nombre ? g.club_nombre : '';
        document.getElementById('winnerPrizeName').textContent = p.descripcion || '—';
        setShowcasePhoto(
            document.getElementById('winnerAvatar'),
            document.getElementById('winnerAvatarPh'),
            g.photo_url || ''
        );
        setShowcasePhoto(
            document.getElementById('winnerPrizeImg'),
            document.getElementById('winnerPrizePh'),
            p.imagen_url || ''
        );
        if (data.premios_pendientes_mensaje) {
            updatePremiosRestantes(
                data.premios_pendientes_mensaje,
                data.premios_pendientes_total ?? 0
            );
        }
        document.getElementById('winnerOverlay').classList.add('is-visible');
        launchConfetti();
    }

    btnGirar.addEventListener('click', async () => {
        const premioId = parseInt(selPremio.value, 10);
        if (!premioId || !SORTEO_ID || spinning) return;

        spinning = true;
        btnGirar.disabled = true;
        ruletaStatus.textContent = 'Girando…';

        try {
            const data = await fetchEjecutar(premioId);
            if (!data.ok) {
                ruletaStatus.textContent = data.message || 'Error en el sorteo';
                spinning = false;
                btnGirar.disabled = false;
                return;
            }

            const winnerCode = data.ganador?.codigo || data.ganador?.usuario_id;
            let codes = data.codigos && data.codigos.length ? data.codigos.slice() : [winnerCode];
            if (winnerCode && !codes.includes(winnerCode)) codes.push(winnerCode);

            if (!data.already) {
                await animateDrumToWinner(codes, winnerCode, 4800);
            } else {
                buildDrum([winnerCode], winnerCode);
            }

            showWinner(data);

            if (!data.already) {
                const opt = selPremio.options[selPremio.selectedIndex];
                opt.dataset.sorteado = '1';
                opt.dataset.ganadorCodigo = String(winnerCode);
                opt.textContent = (opt.dataset.desc || opt.textContent.replace(' ✓', '')) + ' ✓';
                if (typeof data.elegibles_restantes === 'number') {
                    statElegibles.textContent = String(data.elegibles_restantes);
                }
                if (Array.isArray(data.codigos_elegibles)) {
                    poolCodes = data.codigos_elegibles.slice();
                    buildDrum(poolCodes);
                }
            }
            if (data.premios_pendientes_mensaje) {
                updatePremiosRestantes(
                    data.premios_pendientes_mensaje,
                    data.premios_pendientes_total ?? 0
                );
            }
            ruletaStatus.textContent = '¡Premio asignado!';
        } catch (e) {
            ruletaStatus.textContent = 'Error de conexión. Intente de nuevo.';
            btnGirar.disabled = false;
        }
        spinning = false;
    });

    document.getElementById('btnCloseWinner').addEventListener('click', () => {
        document.getElementById('winnerOverlay').classList.remove('is-visible');
        btnGirar.disabled = selPremio.options[selPremio.selectedIndex]?.dataset?.sorteado === '1';
    });

    document.getElementById('btnAdmin').addEventListener('click', () => {
        document.getElementById('adminDrawer').classList.add('is-open');
    });
    document.getElementById('btnCloseAdmin').addEventListener('click', () => {
        document.getElementById('adminDrawer').classList.remove('is-open');
    });

    /* Confetti */
    function launchConfetti() {
        const canvas = document.getElementById('confetti-canvas');
        const ctx = canvas.getContext('2d');
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
        const pieces = Array.from({ length: 120 }, () => ({
            x: Math.random() * canvas.width,
            y: Math.random() * canvas.height - canvas.height,
            r: Math.random() * 6 + 4,
            d: Math.random() * 80 + 40,
            color: ['#fbbf24','#f97316','#a855f7','#ec4899','#22d3ee'][Math.floor(Math.random()*5)],
            tilt: Math.random() * 10 - 5,
            vy: Math.random() * 3 + 2,
        }));
        let frame = 0;
        function draw() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            pieces.forEach(p => {
                ctx.beginPath();
                ctx.fillStyle = p.color;
                ctx.ellipse(p.x, p.y, p.r, p.r * 0.6, p.tilt, 0, Math.PI * 2);
                ctx.fill();
                p.y += p.vy;
                p.x += Math.sin(frame * 0.05 + p.d) * 1.2;
                if (p.y > canvas.height) p.y = -10;
            });
            frame++;
            if (frame < 180) requestAnimationFrame(draw);
            else ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
        draw();
    }
})();
</script>
</body>
</html>
