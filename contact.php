<?php
declare(strict_types=1);
session_start();

// Autoriser uniquement POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Méthode non autorisée');
}

function clean_header(string $v): string {
  // évite l’injection de headers
  return preg_replace("/[\r\n]+/", ' ', $v);
}

$name     = trim($_POST['name']    ?? '');
$email    = trim($_POST['email']   ?? '');
$subject  = trim($_POST['subject'] ?? '');
$message  = trim($_POST['message'] ?? '');
$consent  = isset($_POST['consent']);
$hp       = trim($_POST['website'] ?? '');           // honeypot
$formTime = (int)($_POST['form_time'] ?? 0);
$nowMs    = (int)(microtime(true) * 1000);

// Rate limit simple: 3 envois / 10 min
$_SESSION['submits'] = $_SESSION['submits'] ?? [];
$windowMs = 10 * 60 * 1000;
$_SESSION['submits'] = array_filter($_SESSION['submits'], fn($t) => $nowMs - $t < $windowMs);
if (count($_SESSION['submits']) >= 3) {
  http_response_code(429);
  exit('Trop de tentatives, réessayez plus tard.');
}

// Anti-spam: honeypot (si rempli → bot)
if ($hp !== '') {
  header('Location: /merci.html', true, 303);
  exit;
}

// Anti-spam: temps minimal passé sur la page (≥ 3 s)
if ($formTime === 0 || ($nowMs - $formTime) < 3000) {
  http_response_code(400);
  exit('Envoi trop rapide, merci de réessayer.');
}

// Validation
$errors = [];
if ($name === '' || mb_strlen($name) > 80)           $errors[] = 'Nom invalide.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
    mb_strlen($email) > 120)                          $errors[] = 'Email invalide.';
if ($subject === '' || mb_strlen($subject) > 120)     $errors[] = 'Sujet invalide.';
if ($message === '' || mb_strlen($message) < 10)      $errors[] = 'Message trop court.';
if (!$consent)                                        $errors[] = 'Merci d\'accepter d\'être recontacté.';

if ($errors) {
  http_response_code(400);
  echo implode(' ', $errors);
  exit;
}

// Protection contre l’injection d’en-têtes
if (preg_match("/[\r\n]/", $email . $subject . $name)) {
  http_response_code(400);
  exit('Entrée invalide.');
}

// Prépare l’email
$to          = 'contact@tomcoudroy.fr'; // TODO: ton adresse de réception
$from        = 'contact@tomcoudroy.fr';    // adresse de ton domaine (SPF/DMARC)
$subjectLine = '[Contact] ' . clean_header($subject);

$body = "Nouveau message depuis le formulaire de contact :\n\n"
      . "Nom: $name\n"
      . "Email: $email\n"
      . "Sujet: $subject\n\n"
      . "Message:\n$message\n\n"
      . "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'inconnue') . "\n"
      . "Navigateur: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'inconnu') . "\n";

$headers = [
  'From: ' . clean_header($from),
  'Reply-To: ' . clean_header($email),
  'MIME-Version: 1.0',
  'Content-Type: text/plain; charset=UTF-8',
  'X-Mailer: PHP/' . phpversion(),
  'X-Originating-IP: ' . ($_SERVER['REMOTE_ADDR'] ?? ''),
];

// Encodage sujet UTF-8
$encodedSubject = '=?UTF-8?B?' . base64_encode($subjectLine) . '?=';

// Envoi
$sent = mail($to, $encodedSubject, $body, implode("\r\n", $headers));

// Mémorise l’envoi pour le rate limit
$_SESSION['submits'][] = $nowMs;

if ($sent) {
  // Redirige vers la page de remerciement
  header('Location: /merci.html', true, 303);
  exit;
} else {
  http_response_code(500);
  exit('Impossible d\'envoyer l\'email. Vérifiez la configuration mail() ou utilisez un SMTP.');
}
