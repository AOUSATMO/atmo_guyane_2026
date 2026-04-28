// ===== THEME =====
const html = document.documentElement;
const themeIcon = document.getElementById('theme-icon');
const desktopThemeIcon = document.getElementById('desktop-theme-icon');

function initTheme() {
    const saved = localStorage.getItem('atmo-theme') || 'dark';
    html.setAttribute('data-theme', saved);
    updateThemeIcon(saved);
}

function toggleTheme() {
    const current = html.getAttribute('data-theme');
    const next = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('atmo-theme', next);
    updateThemeIcon(next);
    showToast('Thème changé', next === 'dark' ? 'Mode sombre activé' : 'Mode clair activé', 'info');
}

function updateThemeIcon(theme) {
    const icon = theme === 'dark' ? 'fa-moon' : 'fa-sun';
    if (themeIcon) themeIcon.className = 'fas ' + icon;
    if (desktopThemeIcon) desktopThemeIcon.className = 'fas ' + icon;
}

// ===== SIDEBAR =====
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const icon = document.getElementById('collapse-icon');
    sidebar.classList.toggle('collapsed');
    icon.className = sidebar.classList.contains('collapsed') ? 'fas fa-chevron-right' : 'fas fa-chevron-left';
    localStorage.setItem('sidebar-collapsed', sidebar.classList.contains('collapsed'));
}

function initSidebar() {
    if (localStorage.getItem('sidebar-collapsed') === 'true') {
        document.getElementById('sidebar').classList.add('collapsed');
        document.getElementById('collapse-icon').className = 'fas fa-chevron-right';
    }
}

// ===== MOBILE =====
function toggleMobileMenu() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const hamburger = document.getElementById('hamburger');
    sidebar.classList.toggle('open');
    overlay.classList.toggle('active');
    hamburger.classList.toggle('active');
}

// ===== DRAG & DROP - UNIQUEMENT VIA LA POIGNÉE =====
let draggedCard = null;
let draggedHandle = null;

function initDragAndDrop() {
    const handles = document.querySelectorAll('.drag-handle');
    
    handles.forEach(handle => {
        handle.addEventListener('dragstart', function(e) {
            draggedHandle = this;
            draggedCard = this.closest('.card');
            draggedCard.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            this.style.opacity = '0';
        });
        
        handle.addEventListener('dragend', function() {
            if (draggedCard) draggedCard.classList.remove('dragging');
            if (draggedHandle) draggedHandle.style.opacity = '';
            document.querySelectorAll('.card').forEach(c => c.classList.remove('drag-over'));
            draggedCard = null;
            draggedHandle = null;
            saveCardOrder();
        });
    });

    const cards = document.querySelectorAll('.card');
    cards.forEach(card => {
        card.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
        });
        
        card.addEventListener('dragenter', function(e) {
            if (this !== draggedCard) this.classList.add('drag-over');
        });
        
        card.addEventListener('dragleave', function(e) {
            this.classList.remove('drag-over');
        });
        
        card.addEventListener('drop', function(e) {
            e.stopPropagation();
            this.classList.remove('drag-over');
            if (draggedCard && draggedCard !== this) {
                const all = [...document.querySelectorAll('.card')];
                const di = all.indexOf(draggedCard);
                const ti = all.indexOf(this);
                di < ti ? this.after(draggedCard) : this.before(draggedCard);
            }
        });
    });
}

function saveCardOrder() {
    const order = [...document.querySelectorAll('.card[data-id]')].map(c => c.getAttribute('data-id'));
    localStorage.setItem('atmo-card-order', JSON.stringify(order));
}

function restoreCardOrder() {
    const saved = localStorage.getItem('atmo-card-order');
    if (!saved) return;
    try {
        const order = JSON.parse(saved);
        const grid = document.getElementById('dashboard-grid');
        const cards = [...grid.querySelectorAll('.card[data-id]')];
        order.forEach(id => {
            const card = cards.find(c => c.getAttribute('data-id') === id);
            if (card) grid.appendChild(card);
        });
    } catch(e) {}
}

// ===== TOAST =====
function showToast(title, message, type = 'success') {
    const container = document.getElementById('toast-container');
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    const icons = { success: 'fa-check-circle', error: 'fa-times-circle', warning: 'fa-exclamation-triangle', info: 'fa-info-circle' };
    toast.innerHTML = `<div class="toast-icon"><i class="fas ${icons[type]}"></i></div><div class="toast-content"><strong>${title}</strong><p>${message}</p></div>`;
    container.appendChild(toast);
    toast.offsetHeight;
    toast.classList.add('show');
    setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 500); }, 4000);
}

// ===== MODAL =====
function openModal(title, placeholder, callback) {
    document.getElementById('modal-title').textContent = title;
    document.getElementById('modal-input').placeholder = placeholder;
    document.getElementById('modal').classList.add('active');
    const input = document.getElementById('modal-input');
    input.value = ''; 
    input.focus();
    document.getElementById('modal-confirm').onclick = () => { 
        closeModal(); 
        callback(input.value); 
    };
    input.onkeydown = e => { 
        if (e.key === 'Enter') document.getElementById('modal-confirm').click(); 
    };
}

function closeModal() { 
    document.getElementById('modal').classList.remove('active'); 
}

// ===== OUTPUT =====
function showOutput() {
    document.getElementById('output-panel').classList.add('active');
    setTimeout(() => {
        document.getElementById('output-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }, 100);
}

function closeOutput() { 
    document.getElementById('output-panel').classList.remove('active'); 
}

function setOutput(html) { 
    document.getElementById('output-content').innerHTML = html; 
}

function setLoading(show) { 
    document.getElementById('loader').style.display = show ? 'block' : 'none'; 
}

// ===== ACTIONS =====
function logout() { 
    if (confirm("Êtes-vous sûr de vouloir vous déconnecter ?")) 
        window.location.href = '/logout.php'; 
}

function executeSync() {
    setLoading(true);
    setOutput('<p><i class="fas fa-spinner fa-spin"></i> Synchronisation en cours...</p>');
    showOutput();
    $.ajax({ 
        url: '/execute_script.php', 
        method: 'POST',
        success: function(r) { 
            setLoading(false); 
            setOutput(r); 
            showToast('Succès', 'Synchronisation terminée'); 
        },
        error: function() { 
            setLoading(false); 
            setOutput('<p style="color:var(--danger);"><i class="fas fa-exclamation-circle"></i> Erreur</p>'); 
            showToast('Erreur', 'Échec de la synchro', 'error'); 
        }
    });
}

function openAstreinte() { 
    window.open('/documents/Astriente.pdf', '_blank'); 
    showToast('Ouverture', 'PDF ouvert', 'info'); 
}

function generateReport() {
    setLoading(true); 
    setOutput('<p><i class="fas fa-spinner fa-spin"></i> Génération...</p>'); 
    showOutput();
    $.ajax({ 
        url: '/generate_pdf.php', 
        method: 'POST',
        success: function() { 
            setLoading(false); 
            setOutput('<p style="color:var(--success);"><i class="fas fa-check-circle"></i> PDF généré!</p>'); 
            window.open('/generate_pdf.php', '_blank'); 
            showToast('Succès', 'PDF généré'); 
        },
        error: function() { 
            setLoading(false); 
            setOutput('<p style="color:var(--danger);">Erreur</p>'); 
            showToast('Erreur', 'Échec', 'error'); 
        }
    });
}

function askYear() {
    const cy = new Date().getFullYear();
    openModal('Dépassements annuels', `Année (ex: ${cy})`, year => {
        if (!year || isNaN(year)) { 
            showToast('Erreur', 'Année invalide', 'warning'); 
            return; 
        }
        setLoading(true); 
        setOutput(`<p><i class="fas fa-spinner fa-spin"></i> Recherche ${year}...</p>`); 
        showOutput();
        $.get('/get_depassements.php', { annee: year }, function(r) {
            setLoading(false);
            try { 
                const d = JSON.parse(r); 
                if (d.status === 'success') { 
                    setOutput(`<div style="text-align:center;padding:30px;"><div style="font-size:64px;font-weight:800;background:linear-gradient(135deg,var(--primary),var(--secondary));-webkit-background-clip:text;-webkit-text-fill-color:transparent;">${d.nb_depassements}</div><div style="color:var(--text-secondary);margin-top:10px;">dépassements en <strong>${year}</strong></div></div>`); 
                    showToast('Résultat', `${d.nb_depassements} dépassements`); 
                } else { 
                    setOutput('<p style="color:var(--danger);">' + d.message + '</p>'); 
                } 
            }
            catch(e) { 
                setOutput('<p style="color:var(--danger);">Erreur parsing</p>'); 
            }
        }).fail(function() { 
            setLoading(false); 
            setOutput('<p style="color:var(--danger);">Erreur connexion</p>'); 
            showToast('Erreur', 'Serveur inaccessible', 'error'); 
        });
    });
}

function runProspero() {
    setLoading(true); 
    setOutput('<p><i class="fas fa-spinner fa-spin"></i> Génération Prospero...</p><p style="color:var(--text-muted);font-size:13px;">Jusqu\'à 5 minutes...</p>'); 
    showOutput();
    $.ajax({ 
        url: '/run_prospero.php', 
        method: 'POST', 
        timeout: 300000, 
        dataType: 'json',
        success: function(d) { 
            setLoading(false); 
            if (d.status === 'success') { 
                setOutput(`<div style="text-align:center;padding:20px;"><p style="color:var(--success);font-size:18px;"><i class="fas fa-check-circle"></i> ${d.message}</p><p style="color:var(--text-muted);font-size:14px;margin-bottom:20px;">${d.details}</p><a href="/get_dashboard.php" download="dashboard_prospero.html" class="card-action secondary" style="display:inline-block;max-width:300px;text-decoration:none;"><i class="fas fa-download"></i> Télécharger</a></div>`); 
                showToast('Succès', 'Dashboard généré'); 
            } else { 
                setOutput('<p style="color:var(--danger);">❌ ' + d.message + '</p>'); 
                showToast('Erreur', d.message, 'error'); 
            } 
        },
        error: function(xhr, s, e) { 
            setLoading(false); 
            setOutput(`<p style="color:var(--danger);">Erreur: ${s}</p><pre style="background:var(--input-bg);padding:15px;border-radius:10px;overflow:auto;font-size:12px;">${xhr.responseText}</pre>`); 
            showToast('Erreur', 'Échec Prospero', 'error'); 
        }
    });
}

function showSection(section) {
    document.querySelectorAll('.nav-item').forEach(i => i.classList.remove('active'));
    event.currentTarget.classList.add('active');
}

// ===== INIT =====
document.addEventListener('DOMContentLoaded', () => {
    initTheme(); 
    initSidebar(); 
    initDragAndDrop(); 
    restoreCardOrder();
    
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { 
            closeModal(); 
            if (document.getElementById('sidebar').classList.contains('open')) 
                toggleMobileMenu(); 
        }
    });
    
    setTimeout(() => {
        document.querySelectorAll('.card').forEach((card, i) => {
            card.style.opacity = '0'; 
            card.style.transform = 'translateY(30px)';
            setTimeout(() => { 
                card.style.transition = 'all 0.5s cubic-bezier(0.34,1.56,0.64,1)'; 
                card.style.opacity = '1'; 
                card.style.transform = 'translateY(0)'; 
            }, i * 80);
        });
    }, 300);
});
function setStationFocus(stationId) {
    console.log('🔍 setStationFocus appelé avec:', stationId); 
    
    document.querySelectorAll('.chart-card').forEach(card => {
        card.classList.remove('station-focus');
    });
    
    const target = document.querySelector(`.chart-card[data-station="${stationId}"]`);
    console.log('🎯 Élément trouvé:', target);  
    
    if (target) {
        target.classList.add('station-focus');
        console.log('✅ Classe ajoutée !');  
    }
}

document.getElementById('station-select')?.addEventListener('change', (e) => {
    console.log('📡 Changement de station:', e.target.value);  // ← VÉRIFIE
    setStationFocus(e.target.value);
});