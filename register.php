<?php
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/db.php';

$data     = json_decode(file_get_contents("php://input"), true);
$nom      = trim($data['nom'] ?? '');
$prenom   = trim($data['prenom'] ?? '');
$email    = trim($data['email'] ?? '');
$password = trim($data['password'] ?? '');
$grade    = trim($data['grade'] ?? '');

$competences = $data['competences'] ?? [];
$langues     = $data['langues'] ?? [];

function getRole($grade) {
    if ($grade === 'Pr') return 'ChefLabo';
    return 'Chercheur';
}

function generateLocalOrcid($pdo) {
    do {
        $orcid = sprintf(
            "%04d-%04d-%04d-%04d",
            rand(1000, 9999),
            rand(1000, 9999),
            rand(1000, 9999),
            rand(1000, 9999)
        );

        $stmt = $pdo->prepare("SELECT id_chercheur FROM chercheur WHERE orcid_id = ?");
        $stmt->execute([$orcid]);
        $existsChercheur = $stmt->fetch();

        $existsStaff = false;
        try {
            $stmt = $pdo->prepare("SELECT id FROM orcid_staff WHERE orcid_id = ?");
            $stmt->execute([$orcid]);
            $existsStaff = $stmt->fetch();
        } catch (PDOException $e) {
            $existsStaff = false;
        }

    } while ($existsChercheur || $existsStaff);

    return $orcid;
}

$role = getRole($grade);

if (!$nom || !$prenom || !$email || !$password) {
    http_response_code(400);
    echo json_encode(["error" => "Tous les champs sont obligatoires"]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(["error" => "Format email invalide"]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id_user FROM utilisateur WHERE email = ?");
    $stmt->execute([$email]);

    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode(["error" => "Email déjà utilisé"]);
        exit;
    }

     $orcid = trim($data['orcid'] ?? '');

$orcid = trim($data['orcid'] ?? '');

if (!$orcid) {
    http_response_code(400);
    echo json_encode(["error" => "ORCID est obligatoire"]);
    exit;
}
    $hashed = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO utilisateur (nom, prenom, email, password, role, grade)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$nom, $prenom, $email, $hashed, $role, $grade]);

    $id_user = $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        INSERT INTO chercheur 
        (orcid_id, justificatif_statut, id_user, id_equipe, competences, langues)
        VALUES (?, ?, ?, NULL, ?, ?)
    ");

    $stmt->execute([
        $orcid,
        $grade,
        $id_user,
        json_encode($competences),
        json_encode($langues)
    ]);

    $pdo->commit();

    http_response_code(201);
    echo json_encode([
        "success" => true,
        "message" => "Compte créé avec succès",
        "orcid" => $orcid
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode(["error" => "Erreur DB: " . $e->getMessage()]);
}
?>