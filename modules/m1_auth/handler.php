<?php
declare(strict_types=1);



$rest = $GLOBALS['__route']['rest'] ?? '';
$method=http_method();
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
if($rest=='/login' && $method=='POST'){
    $input = json_body();
    $username = trim((string)($input['username'] ?? ''));
    $password=(string) ($input['password'] ?? '');

    $fields=[];
    if($username=='')
        $fields['username'] ="required";
    if($password=='')
        $fields['password']="required";
    if(!empty($fields))
        send_error(422,'VALIDATION',['fields' =>$fields]);
    $pdo =db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([ $username]);
    $user = $stmt->fetch();
    if(!$user || !password_verify($password ,(string) $user['password_hash'])){
        send_error(401,"INVALID_CREDENTIALS");
    }

     session_regenerate_id(true);
      $_SESSION['user_id']= (int)$user['id'];
      $_SESSION['username']=(string) $user['username'];
      $_SESSION['is_admin'] =(int) $user['is_admin'];
      $_SESSION['csrf'] = bin2hex(random_bytes(16));

          send_json(200, [
        'id' => (int)$user['id'],
        'username' => (string)$user['username'],
        'is_admin' => (int)$user['is_admin'],
        'token' => $_SESSION['csrf'],
        'message' => 'Login successful.',
        'user' => [
            'id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'is_admin' => (int)$user['is_admin'],
        ],
    ]);
}
if ($rest === '/register' && $method === 'POST') {
    $input = json_body();
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $isAdmin = !empty($input['is_admin']) ? 1 : 0;

    if ($username === '') {
        send_error(422, 'VALIDATION', ['fields' => ['username' => 'required']]);
    } 

     $pdo = db();
    $check = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $check->execute([$username]);
    if ($check->fetch()) {
        send_error(409, 'USERNAME_TAKEN');
    }

    $fields = [];
    if ($username === '') {
        $fields['username'] = 'required';
    } elseif (strlen($username) > 50) {
        $fields['username'] = 'too_long';
    }
    if ($password === '') {
        $fields['password'] = 'required';
    } elseif (strlen($password) < 6) {
        $fields['password'] = 'too_short';
    }
    if (!empty($fields)) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

   
   $newId = (int)db_insert_and_get_id($pdo, 'users',
    ['id' => (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM users')->fetchColumn(),
     'username' => $username,
      'password_hash' => password_hash($password, PASSWORD_DEFAULT), 
    'is_admin' => $isAdmin]);

    $_SESSION['user_id']=$newId;
    $_SESSION['username']=$username;
    $_SESSION['is_admin'] =$isAdmin;

       send_json(201, [
        'id' => $newId,
        'username' => $username,
        'is_admin' => $isAdmin,
        'message' => 'Registration successful.',
        'user' => [
            'id' => $newId,
            'username' => $username,
            'is_admin' => $isAdmin,
        ],
    ]);

}

if ($rest === '/me' && $method === 'GET') {

    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        send_error(401, 'AUTH_REQUIRED');
    }

    send_json(200, [
        'id' => (int) $userId,
        'username' => (string) ($_SESSION['username'] ?? ''),
        'is_admin' => (int) ($_SESSION['is_admin'] ?? 0),
        'user' => [
            'id' => (int) $userId,
            'username' => (string) ($_SESSION['username'] ?? ''),
            'is_admin' => (int) ($_SESSION['is_admin'] ?? 0),
        ],
    ]);
}

if ($rest === '/logout' && $method === 'POST') {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    send_json(200, ['ok' => true]);
}

send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm1_auth', 'rest' => $rest]);
 