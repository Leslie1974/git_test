<?php
// =============================================
// CONFIGURATION BASE DE DONNÉES (À MODIFIER)
// =============================================
$db_host = 'localhost';
$db_name = 'gestion_stocks';
$db_user = 'root';
$db_pass = '';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}

// =============================================
// GESTION DE SESSION & AUTHENTIFICATION
// =============================================
session_start();

function estConnecte() {
    return isset($_SESSION['utilisateur_id']);
}

function redirigerSiNonConnecte() {
    if (!estConnecte()) {
        header('Location: ?page=login');
        exit;
    }
}

function getUtilisateurConnecte() {
    global $pdo;
    if (!estConnecte()) return null;
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ?");
    $stmt->execute([$_SESSION['utilisateur_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// =============================================
// ROUTEUR SIMPLE
// =============================================
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
// Pages autorisées sans connexion
$pages_publiques = ['login', 'logout'];

if (!estConnecte() && !in_array($page, $pages_publiques)) {
    header('Location: ?page=login');
    exit;
}

// Traitement des actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'login':
                $email = trim($_POST['email']);
                $password = $_POST['password'];
                $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if ($user && password_verify($password, $user['mot_de_passe'])) {
                    $_SESSION['utilisateur_id'] = $user['id'];
                    header('Location: ?page=dashboard');
                    exit;
                } else {
                    $erreur_login = "Email ou mot de passe incorrect.";
                }
                break;

            case 'mouvement':
                if (!estConnecte()) break;
                $produit_id = $_POST['produit_id'];
                $type = $_POST['type'];
                $quantite = (int)$_POST['quantite'];
                    $commentaire = isset($_POST['commentaire']) ? $_POST['commentaire'] : '';                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("INSERT INTO mouvements_stock (produit_id, type_mouvement, quantite, utilisateur_id, commentaire) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$produit_id, $type, $quantite, $_SESSION['utilisateur_id'], $commentaire]);
                    if ($type === 'entree') {
                        $stmt = $pdo->prepare("UPDATE produits SET quantite = quantite + ? WHERE id = ?");
                    } else {
                        $stmt = $pdo->prepare("UPDATE produits SET quantite = quantite - ? WHERE id = ?");
                    }
                    $stmt->execute([$quantite, $produit_id]);
                    $pdo->commit();
                    $message = "Mouvement enregistré avec succès.";
                    $typeMessage = "success";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $message = "Erreur : " . $e->getMessage();
                    $typeMessage = "danger";
                }
                break;

            case 'expedition':
                if (!estConnecte()) break;
                $reference = trim($_POST['reference_exp']);
                $destinataire = trim($_POST['destinataire']);
                $adresse = trim($_POST['adresse_livraison']);
                try {
                    $stmt = $pdo->prepare("INSERT INTO expeditions (reference_exp, destinataire, adresse_livraison, utilisateur_id) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$reference, $destinataire, $adresse, $_SESSION['utilisateur_id']]);
                    $message = "Expédition créée avec succès.";
                    $typeMessage = "success";
                } catch (Exception $e) {
                    $message = "Erreur : " . $e->getMessage();
                    $typeMessage = "danger";
                }
                break;
        }
    }
}

// =============================================
// DÉBUT DU TEMPLATE HTML
// =============================================
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Stocks & Logistique</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; }
        .navbar-brand { font-weight: bold; }
        .card { box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); border: none; margin-bottom: 1.5rem; }
        .table-warning { --bs-table-bg: #fff3cd; }
    </style>
</head>
<body>
<?php
// =============================================
// AFFICHAGE DES PAGES
// =============================================

// ----- PAGE DE CONNEXION -----
if ($page === 'login') {
    if (estConnecte()) {
        header('Location: ?page=dashboard');
        exit;
    }
    ?>
    <div class="container">
        <div class="row justify-content-center mt-5">
            <div class="col-md-5">
                <div class="card shadow">
                    <div class="card-header bg-primary text-white text-center">
                        <h3><i class="bi bi-box-seam"></i> Connexion</h3>
                    </div>
                    <div class="card-body">
                        <?php if (isset($erreur_login)): ?>
                            <div class="alert alert-danger"><?= $erreur_login ?></div>
                        <?php endif; ?>
                        <form method="post">
                            <input type="hidden" name="action" value="login">
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Mot de passe</label>
                                <input type="password" class="form-control" name="password" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Se connecter</button>
                        </form>
                        <hr>
                        <div class="small text-muted">admin@example.com / admin123</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
    exit;
}

// ----- DÉCONNEXION -----
if ($page === 'logout') {
    session_destroy();
    header('Location: ?page=login');
    exit;
}

// À partir d'ici, l'utilisateur est connecté
$utilisateur = getUtilisateurConnecte();
?>
<!-- Barre de navigation -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="?page=dashboard"><i class="bi bi-box-seam"></i> StockLog</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item">
          <a class="nav-link <?= $page == 'dashboard' ? 'active' : '' ?>" href="?page=dashboard"><i class="bi bi-speedometer2"></i> Tableau de bord</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $page == 'stocks' ? 'active' : '' ?>" href="?page=stocks"><i class="bi bi-box"></i> Stocks</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $page == 'logistique' ? 'active' : '' ?>" href="?page=logistique"><i class="bi bi-truck"></i> Logistique</a>
        </li>
      </ul>
      <span class="navbar-text me-3">
        <i class="bi bi-person-circle"></i> <?= htmlspecialchars($utilisateur['nom']) ?> (<?= $utilisateur['role'] ?>)
      </span>
      <a href="?page=logout" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i> Déconnexion</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
<?php
// Affichage des messages
if (isset($message)) {
echo '<div class="alert alert-'.(isset($typeMessage) ? $typeMessage : 'info').'">'.$message.'</div>';}
?>

<?php
// ----- TABLEAU DE BORD -----
if ($page === 'dashboard') {
    $totalProduits = $pdo->query("SELECT COUNT(*) FROM produits")->fetchColumn();
    $stockFaible = $pdo->query("SELECT COUNT(*) FROM produits WHERE quantite <= seuil_alerte")->fetchColumn();
    $expeditionsEnCours = $pdo->query("SELECT COUNT(*) FROM expeditions WHERE statut IN ('preparee', 'en_cours')")->fetchColumn();
    $mouvements = $pdo->query("
        SELECT m.*, p.designation, u.nom as utilisateur_nom 
        FROM mouvements_stock m
        JOIN produits p ON m.produit_id = p.id
        LEFT JOIN utilisateurs u ON m.utilisateur_id = u.id
        ORDER BY m.date_mouvement DESC LIMIT 5
    ")->fetchAll();
    ?>
    <h1 class="mb-4"><i class="bi bi-speedometer2"></i> Tableau de bord - <?= htmlspecialchars($utilisateur['nom']) ?></h1>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card text-white bg-primary">
                <div class="card-body d-flex justify-content-between">
                    <div><h5>Produits</h5><h2><?= $totalProduits ?></h2></div>
                    <i class="bi bi-box" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-warning">
                <div class="card-body d-flex justify-content-between">
                    <div><h5>Stock faible</h5><h2><?= $stockFaible ?></h2></div>
                    <i class="bi bi-exclamation-triangle" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-info">
                <div class="card-body d-flex justify-content-between">
                    <div><h5>Expéditions en cours</h5><h2><?= $expeditionsEnCours ?></h2></div>
                    <i class="bi bi-truck" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5><i class="bi bi-clock-history"></i> Derniers mouvements</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr><th>Date</th><th>Produit</th><th>Type</th><th>Qté</th><th>Utilisateur</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($mouvements as $m): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($m['date_mouvement'])) ?></td>
                        <td><?= htmlspecialchars($m['designation']) ?></td>
                        <td><span class="badge bg-<?= $m['type_mouvement']=='entree'?'success':'danger' ?>"><?= $m['type_mouvement'] ?></span></td>
                        <td><?= $m['quantite'] ?></td>
<td><?= htmlspecialchars(isset($m['utilisateur_nom']) ? $m['utilisateur_nom'] : 'Système') ?></td>                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

// ----- GESTION DES STOCKS -----
elseif ($page === 'stocks') {
    $produits = $pdo->query("SELECT * FROM produits ORDER BY designation")->fetchAll();
    ?>
    <h1 class="mb-4"><i class="bi bi-box"></i> Gestion des stocks</h1>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5>Produits en stock</h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalMouvement">
                <i class="bi bi-plus-circle"></i> Nouveau mouvement
            </button>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr><th>Référence</th><th>Désignation</th><th>Quantité</th><th>Seuil</th><th>Prix unitaire</th><th>Emplacement</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($produits as $p): ?>
                    <tr class="<?= $p['quantite'] <= $p['seuil_alerte'] ? 'table-warning' : '' ?>">
                        <td><?= htmlspecialchars($p['reference']) ?></td>
                        <td><?= htmlspecialchars($p['designation']) ?></td>
                        <td><?= $p['quantite'] ?></td>
                        <td><?= $p['seuil_alerte'] ?></td>
                        <td><?= number_format($p['prix_unitaire'],2,',',' ') ?> €</td>
                        <td><?= htmlspecialchars($p['emplacement']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal mouvement -->
    <div class="modal fade" id="modalMouvement" tabindex="-1">
        <div class="modal-dialog">
            <form method="post">
                <input type="hidden" name="action" value="mouvement">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Nouveau mouvement de stock</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Produit</label>
                            <select class="form-select" name="produit_id" required>
                                <option value="">Sélectionner un produit</option>
                                <?php foreach ($produits as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['designation']) ?> (<?= $p['reference'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Type</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="type" value="entree" id="entree" checked>
                                <label class="form-check-label" for="entree">Entrée</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="type" value="sortie" id="sortie">
                                <label class="form-check-label" for="sortie">Sortie</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Quantité</label>
                            <input type="number" class="form-control" name="quantite" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Commentaire</label>
                            <textarea class="form-control" name="commentaire" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php
}

// ----- GESTION LOGISTIQUE -----
elseif ($page === 'logistique') {
    $expeditions = $pdo->query("
        SELECT e.*, u.nom as cree_par 
        FROM expeditions e 
        LEFT JOIN utilisateurs u ON e.utilisateur_id = u.id 
        ORDER BY e.date_creation DESC
    ")->fetchAll();
    ?>
    <h1 class="mb-4"><i class="bi bi-truck"></i> Gestion logistique</h1>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5>Expéditions</h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalExpedition">
                <i class="bi bi-plus-circle"></i> Nouvelle expédition
            </button>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr><th>Référence</th><th>Destinataire</th><th>Adresse</th><th>Statut</th><th>Date création</th><th>Créé par</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($expeditions as $exp): ?>
                    <tr>
                        <td><?= htmlspecialchars($exp['reference_exp']) ?></td>
                        <td><?= htmlspecialchars($exp['destinataire']) ?></td>
                        <td><?= htmlspecialchars($exp['adresse_livraison']) ?></td>
                        <td>
                        <?php
                            switch ($exp['statut']) {
                                case 'preparee':
                                $badge = 'secondary';
                                break;
                                case 'en_cours':
                                 $badge = 'warning';
                                    break;
                                    case 'livree':
                                    $badge = 'success';
                                    break;
                                case 'annulee':
                                $badge = 'danger';
                                break;
                                default:
                                 $badge = 'light';
                                 break;
                                }
                        ?>
                            <span class="badge bg-<?= $badge ?>"><?= $exp['statut'] ?></span>
                        </td>
                        <td><?= isset($exp['date_creation']) ? date('d/m/Y H:i', strtotime($exp['date_creation'])) : '—' ?></td>
                        <td><?= htmlspecialchars(isset($exp['cree_par']) ? $exp['cree_par'] : 'Système') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal expédition -->
    <div class="modal fade" id="modalExpedition" tabindex="-1">
        <div class="modal-dialog">
            <form method="post">
                <input type="hidden" name="action" value="expedition">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Nouvelle expédition</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Référence</label>
                            <input type="text" class="form-control" name="reference_exp" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Destinataire</label>
                            <input type="text" class="form-control" name="destinataire" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Adresse de livraison</label>
                            <textarea class="form-control" name="adresse_livraison" rows="2" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">Créer</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php
}
?>
</div> <!-- Fin container -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
