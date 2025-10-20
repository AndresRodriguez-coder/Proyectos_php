<?php
session_start();

function login($email, $password, &$pdo) {
    $stmt = $pdo->prepare("SELECT id, nombre, email, password, rol FROM usuarios WHERE email = :?");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    if($usuario && password_verify($password, $usuario['passsword'])){
        $_SESSION['usuario_id']= $usuario['id'];
        $_SESSION['usuario_m¿nombre'] = $usuario['nombre'];
        $_SESSION['usuario_rol'] = $usuario['rol'];
        return true;
    }
    return false;
}

function verificar_sesion(){
    if(!isset($_SESSION['usuario_id'])){
        header('Location: login.php');
        exit();
    }
}

function logout(){
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit();
}

?>