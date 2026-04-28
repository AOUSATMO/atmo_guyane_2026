<?php
// Nécessite que $username soit défini (inclus via config.php)
?>
<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
    <div class="logo-area">
        <h1> Atmo</h1><span>Guyane</span>
        <button class="collapse-btn" onclick="toggleSidebar()" title="Réduire/Agrandir">
            <i class="fas fa-chevron-left" id="collapse-icon"></i>
        </button>
    </div>

    <div class="user-badge">
        <i class="fas fa-user-circle"></i>
        <div>
            <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
            <div class="user-status"><span class="status-dot"></span>En ligne</div>
        </div>
    </div>

    <div class="nav-section">
        <div class="nav-section-title">Principal</div>
        <a href="#" class="nav-item active" data-tooltip="Dashboard" onclick="showSection('dashboard')">
            <i class="fas fa-home"></i><span>Dashboard</span>
        </a>
    </div>

    <?php if ($username === 'atmo'): ?>
    <div class="nav-section">
        <div class="nav-section-title">Historique</div>
        <a href="/depassement_annuelle.php" class="nav-item" data-tooltip="Épisodes passés">
            <i class="fas fa-history"></i><span>Épisodes passés</span>
        </a>
    </div>
    <?php else: ?>

    <div class="nav-section">
        <div class="nav-section-title">Outils</div>
        <button class="nav-item" data-tooltip="Synchronisation" onclick="executeSync()">
            <i class="fas fa-sync-alt"></i><span>Synchronisation</span>
        </button>
        <button class="nav-item" data-tooltip="Astreinte PDF" onclick="openAstreinte()">
            <i class="fas fa-file-pdf"></i><span>Astreinte PDF</span>
        </button>
        <button class="nav-item" data-tooltip="Rapport Indice" onclick="generateReport()">
            <i class="fas fa-chart-bar"></i><span>Rapport Indice</span>
        </button>
        <a href="/graphe.php" class="nav-item" data-tooltip="Graphe Prédiction">
            <i class="fas fa-chart-line"></i><span>Graphe Prédiction</span>
        </a>
    </div>

    <div class="nav-section">
        <div class="nav-section-title">Analyse</div>
        <a href="/depassement_annuelle.php" class="nav-item" data-tooltip="Historique Épisodes">
            <i class="fas fa-exclamation-triangle"></i><span>Historique Épisodes</span>
        </a>
        <button class="nav-item" data-tooltip="Dépassements Annuel" onclick="askYear()">
            <i class="fas fa-calendar-alt"></i><span>Dépassements Annuel</span>
        </button>
        <button class="nav-item" data-tooltip="Prospero Dashboard" onclick="runProspero()">
            <i class="fas fa-satellite"></i><span>Prospero Dashboard</span>
        </button>
    </div>

    <?php if ($username === 'user1' || $username === 'mouad'): ?>
    <div class="nav-section">
        <div class="nav-section-title">Admin</div>
        <a href="/rss_viewer.php" class="nav-item" data-tooltip="Flux RSS Vidéos">
            <i class="fas fa-rss"></i><span>Flux RSS Vidéos</span>
        </a>
        <a href="/voir_logs.php" class="nav-item" data-tooltip="Logs Système">
            <i class="fas fa-terminal"></i><span>Logs Système</span>
        </a>
    </div>
    <?php endif; ?>

    <?php endif; ?>

    <button class="nav-item logout-btn" data-tooltip="Déconnexion" onclick="logout()">
        <i class="fas fa-sign-out-alt"></i><span>Déconnexion</span>
    </button>
</aside>