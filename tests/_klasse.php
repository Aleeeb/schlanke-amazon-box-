<?php
// Hilfe für Tests: seit 0.99.32 liegen reine Backend-Methoden in SAB_Admin (inc/admin.php). Liefert die Klasse, in der die Methode wirklich steht.
function sab_kl(string $m): string {
    if (!class_exists('SAB_Admin', false)) { require_once dirname(__DIR__) . '/inc/admin.php'; }
    return method_exists('SAB', $m) ? 'SAB' : 'SAB_Admin';
}
