<!-- GRID CARDS -->
<div class="dashboard-grid" id="dashboard-grid">
    <?php if ($username !== 'atmo'): ?>
    
    <div class="card fade-in" data-id="sync" style="animation-delay: 0.2s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group">
                <h3>Synchronisation</h3>
                <p>Mettre à jour les données en temps réel depuis les sources</p>
            </div>
            <div class="card-icon purple"><i class="fas fa-sync-alt"></i></div>
        </div>
        <button class="card-action" onclick="executeSync()"><i class="fas fa-play"></i> Lancer la synchro</button>
    </div>

    <div class="card fade-in" data-id="astreinte" style="animation-delay: 0.25s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Astreinte</h3><p>Consulter le document PDF d'astreinte opérationnelle</p></div>
            <div class="card-icon red"><i class="fas fa-file-pdf"></i></div>
        </div>
        <button class="card-action danger" onclick="openAstreinte()"><i class="fas fa-eye"></i> Ouvrir le PDF</button>
    </div>

    <div class="card fade-in" data-id="rapport" style="animation-delay: 0.3s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Rapport Indice</h3><p>Générer le rapport PDF des indices de qualité d'air</p></div>
            <div class="card-icon green"><i class="fas fa-chart-bar"></i></div>
        </div>
        <button class="card-action" onclick="generateReport()"><i class="fas fa-file-download"></i> Générer PDF</button>
    </div>

    <div class="card fade-in" data-id="graphe" style="animation-delay: 0.35s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Graphe Prédiction</h3><p>Visualiser les prévisions de qualité d'air sur le territoire</p></div>
            <div class="card-icon blue"><i class="fas fa-chart-line"></i></div>
        </div>
        <a href="/graphe.php" class="card-action secondary"><i class="fas fa-external-link-alt"></i> Voir les graphes</a>
    </div>

    <div class="card fade-in" data-id="depassements" style="animation-delay: 0.4s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Dépassements</h3><p>Analyser les dépassements annuels par polluant</p></div>
            <div class="card-icon orange"><i class="fas fa-exclamation-triangle"></i></div>
        </div>
        <button class="card-action warning" onclick="askYear()"><i class="fas fa-search"></i> Rechercher par année</button>
    </div>

    <div class="card fade-in" data-id="prospero" style="animation-delay: 0.45s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Prospero</h3><p>Dashboard satellite et données Prospero en temps réel</p></div>
            <div class="card-icon indigo"><i class="fas fa-satellite"></i></div>
        </div>
        <button class="card-action secondary" onclick="runProspero()"><i class="fas fa-rocket"></i> Générer Dashboard</button>
    </div>

    <div class="card fade-in" data-id="historique" style="animation-delay: 0.5s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Historique</h3><p>Consulter l'historique complet des épisodes de pollution</p></div>
            <div class="card-icon teal"><i class="fas fa-history"></i></div>
        </div>
        <a href="/depassement_annuelle.php" class="card-action"><i class="fas fa-archive"></i> Voir l'historique</a>
    </div>

    <?php if ($username === 'user1' || $username === 'mouad'): ?>
    <div class="card fade-in" data-id="rss" style="animation-delay: 0.55s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Flux RSS</h3><p>Vidéos et actualités en direct depuis les flux</p></div>
            <div class="card-icon blue"><i class="fas fa-rss"></i></div>
        </div>
        <a href="/rss_viewer.php" class="card-action secondary"><i class="fas fa-play-circle"></i> Voir les flux</a>
    </div>

    <div class="card fade-in" data-id="logs" style="animation-delay: 0.6s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Logs Système</h3><p>Historique des exécutions et événements système</p></div>
            <div class="card-icon orange"><i class="fas fa-terminal"></i></div>
        </div>
        <a href="/voir_logs.php" class="card-action warning"><i class="fas fa-list"></i> Consulter les logs</a>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="card fade-in" data-id="historique" style="animation-delay: 0.2s;">
        <div class="drag-handle" draggable="true" title="Glisser pour réorganiser">
            <i class="fas fa-grip-lines"></i>
        </div>
        <div class="card-header">
            <div class="card-title-group"><h3>Historique des épisodes</h3><p>Consulter les épisodes passés de pollution</p></div>
            <div class="card-icon purple"><i class="fas fa-history"></i></div>
        </div>
        <a href="/depassement_annuelle.php" class="card-action"><i class="fas fa-arrow-right"></i> Accéder</a>
    </div>
    <?php endif; ?>
</div>