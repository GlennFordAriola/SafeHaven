<?php
require '../config/function.php';
require '../config/db_connect.php';       // $conn (MySQLi for XAMPP)
require '../config/supabase_connect.php'; // $pdo  (PDO for Supabase)

/**
 * Deletes a case from Supabase/PDO.
 *
 * @param PDO $pdo
 * @param int|null $id
 * @param string|null $caseno
 * @return bool
 */
function deleteSupabaseCase($pdo, $id = null, $caseno = null) {
    try {
        if (isset($id)) {
            $stmt = $pdo->prepare("DELETE FROM cases WHERE id = :id");
            $stmt->bindParam(':id', $id);
        } else {
            $stmt = $pdo->prepare("DELETE FROM cases WHERE caseno = :caseno");
            $stmt->bindParam(':caseno', $caseno);
        }
        return (bool)$stmt->execute();
    } catch (Exception $e) {
        error_log('Supabase delete error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Deletes a case from local XAMPP/MySQLi and removes its image file.
 * Automatically detects if 'id' column exists; if not, uses 'caseno'.
 *
 * @param mysqli $conn
 * @param array $case
 * @param int|null $id
 * @param string|null $caseno
 * @return bool
 */
function deleteLocalCase($conn, $case, $id = null, $caseno = null) {
    // Check if 'id' column exists in local table
    $idExists = false;
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `cases` LIKE 'id'");
    if ($res && mysqli_num_rows($res) > 0) $idExists = true;

    if ($idExists && isset($id)) {
        $stmt = mysqli_prepare($conn, "DELETE FROM `cases` WHERE `id` = ?");
        if (!$stmt) { error_log("MySQL prepare failed: " . mysqli_error($conn)); return false; }
        mysqli_stmt_bind_param($stmt, "i", $id);
    } else {
        $stmt = mysqli_prepare($conn, "DELETE FROM `cases` WHERE `caseno` = ?");
        if (!$stmt) { error_log("MySQL prepare failed: " . mysqli_error($conn)); return false; }
        mysqli_stmt_bind_param($stmt, "s", $caseno);
    }

    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // Remove local image file if exists
    if ($success) {
        $imageVal = isset($case['image']) ? trim($case['image']) : '';
        if ($imageVal !== '' && !preg_match('#^https?://#i', $imageVal)) {
            $rel = ltrim($imageVal, '/\\');
            if (stripos($rel, 'assets/uploads/cases/') !== false) {
                $imagePath = __DIR__ . '/../' . $rel;
            } elseif (basename($rel) === $rel) {
                $imagePath = __DIR__ . '/../assets/uploads/cases/' . $rel;
            } else {
                $imagePath = __DIR__ . '/../' . $rel;
            }
            if (!empty($imagePath) && file_exists($imagePath)) {
                @unlink($imagePath);
            }
        }
    }

    return $success;
}

if (isset($_GET['id'])) {
    $raw = validate($_GET['id']);

    try {
        // Decide if numeric id or string caseno
        if (ctype_digit($raw)) {
            $id = (int)$raw;
            $q = $pdo->prepare("SELECT * FROM cases WHERE id = :id LIMIT 1");
            $q->execute([':id' => $id]);
        } else {
            $caseno = $raw;
            $q = $pdo->prepare("SELECT * FROM cases WHERE caseno = :caseno LIMIT 1");
            $q->execute([':caseno' => $caseno]);
        }

        if ($q->rowCount() > 0) {
            $case = $q->fetch(PDO::FETCH_ASSOC);

            // --- Delete Supabase ---
            $supabaseDeleted = deleteSupabaseCase($pdo, $id ?? null, $caseno ?? null);

            // --- Delete Local XAMPP ---
            $xamppDeleted = deleteLocalCase($conn, $case, $id ?? null, $caseno ?? null);

            // --- Redirect ---
            if ($supabaseDeleted || $xamppDeleted) {
                redirect('cases.php', 'Case Deleted Successfully');
            } else {
                redirect('cases.php', 'Something Went Wrong');
            }

        } else {
            redirect('cases.php', 'Case Not Found');
        }

    } catch (Exception $e) {
        redirect('cases.php', 'Error: ' . $e->getMessage());
    }

} else {
    redirect('cases.php', 'No Case ID Found');
}
