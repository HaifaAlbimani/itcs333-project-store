<?php
declare(strict_types=1);



$rest = $GLOBALS['__route']['rest'] ?? '';
$method=http_method();
if($rest=='/login' && $method=='POST'){
    $input = json_body();
    $username = trim((string)($input['username'] ?? ''));
    $password=(string) ($input['password'] ?? '');

    $fields=[];
    if($username=='')
        $fields['username'] ="Username is required.";
    if($password=='')
        $fields['password']="Password is required.";
    if(!empty($fields))
        send_error(422,'VALIDATION',['fields' =>$fields]);
    $pdo =db();
    $stmt = $pdo->prepare('SELECT id, username, password_hash, is_admin FROM users WHERE username = :username LIMIT 1');
    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch();
    if(!$user || !password_verify($password ,(string) $user['password_hash'])){
        send_error(401,"INVALID_CREDENTIALS");
    }
      $_SESSION['user_id']= (int)$user['id'];
      $_SESSION['username']=(string) $user['username'];
      $_SESSION['is_admin'] =(int) $user['is_admin'];

         send_json(200, [
        'message' => 'Login successful.',
        'id' => (int) $user['id'],
        'username' => (string) $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'user' => [
        'id' => (int) $user['id'],
        'username' => (string) $user['username'],
        'is_admin' => (int) $user['is_admin'],
    ],
]);
}
if ($rest === '/register' && $method === 'POST') {
    $input = json_body();
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');

    if ($username === '') {
        send_error(422, 'VALIDATION', [
            'fields' => ['username' => 'Username is required.'],
        ]);
    }

    $pdo = db();
    $check = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $check->execute([$username]);
    if ($check->fetch()) {
        send_error(409, 'CONFLICT', [
            'fields' => ['username' => 'Username is already taken.'],
        ]);
    }

    $fields = [];
    if (strlen($username) > 50) {
        $fields['username'] = 'Username must be 50 characters or fewer.';
    }
    if ($password === '') {
        $fields['password'] = 'Password is required.';
    } elseif (strlen($password) < 6) {
        $fields['password'] = 'Password must be at least 6 characters.';
    }
    if (!empty($fields)) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $newId = (int)db_insert_and_get_id($pdo, 'users', [
        'username' => $username,
        'password_hash' => $hash,
        'is_admin' => 0,
    ]);

    $_SESSION['user_id'] = $newId;
    $_SESSION['username'] = $username;
    $_SESSION['is_admin'] = 0;

    send_json(201, [
        'message' => 'Registration successful.',
        'id' => $newId,
        'username' => $username,
        'is_admin' => 0,
        'user' => [
            'id' => $newId,
            'username' => $username,
            'is_admin' => 0,
        ],
    ]);
}


    $hash = password_hash($password,PASSWORD_DEFAULT);
    $newId = db_insert_and_get_id($pdo,'users',[
        'username' => $username,
        'password_hash' => $hash,
        'is_admin' =>0,
    ]);
    $_SESSION['user_id']=$newId;
    $_SESSION['username']=$username;
    $_SESSION['is_admin'] =0;

    send_json(201,[
        'message' =>'Registration successful.',
        'user' =>[
            'id' => $newId,
            'username' => $username,
            'is_admin' =>0,
        ]
    ]);



if ($rest === '/me' && $method === 'GET') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        send_error(401, 'UNAUTHORIZED');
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

    send_json(200, [
        'message' => 'Logged out.',
    ]);
}

send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm1_auth', 'rest' => $rest]);
 