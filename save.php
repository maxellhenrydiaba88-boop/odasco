<?php
$pdo = new PDO("mysql:host=localhost;dbname=odasco_voting","root","");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$data = json_decode(file_get_contents("php://input"), true);

if($data){

    $stmt = $pdo->prepare("
        INSERT INTO certificates
        (full_name, description, date_created, image)
        VALUES (:full_name, :description, :date_created, :image)
    ");

    $stmt->execute([
        ':full_name' => $data['full_name'],
        ':description' => $data['description'],
        ':date_created' => $data['date_created'],
        ':image' => $data['image']
    ]);

    echo "Saved";
}
?>