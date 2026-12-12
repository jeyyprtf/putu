<?php

// Positive references keep existing sessions valid. Negative references belong to the personal table.
function pai_task_source(): string
{
    $sql = "SELECT t.id_tugas AS id, t.judul_tugas AS title, m.nama_matkul AS course, t.deadline,
            COALESCE(p.status, 'todo') AS status, p.diarsipkan_at AS archived_at, FALSE AS personal
        FROM tugas t JOIN mata_kuliah m USING (id_matkul)
        LEFT JOIN progres_tugas p ON p.id_tugas = t.id_tugas AND p.id_user = :user
        WHERE m.id_kelas = :class AND t.aktif";
    if (db_one("SELECT to_regclass('public.tugas_pribadi') IS NOT NULL AS ready")['ready']) {
        $sql .= " UNION ALL
            SELECT -p.id_tugas_pribadi, p.judul, m.nama_matkul, p.deadline, p.status, p.diarsipkan_at, TRUE
            FROM tugas_pribadi p JOIN users u USING (id_user)
            LEFT JOIN mata_kuliah m ON m.id_matkul = p.id_matkul AND m.id_kelas = u.id_kelas
            WHERE p.id_user = :user AND u.id_kelas = :class AND (p.id_matkul IS NULL OR m.id_matkul IS NOT NULL)";
    }
    return " FROM ($sql) AS task ";
}

function pai_task_data(int $class, int $user, DateTimeImmutable $now): array
{
    $source = pai_task_source();
    $params = ['class' => $class, 'user' => $user, 'now' => $now->format(DATE_ATOM)];
    // Keep the nearest deadlines, most recent overdue tasks and archives independently.
    $tasks = db_all("WITH scoped AS (SELECT *, CASE WHEN archived_at IS NOT NULL THEN 'archive'
            WHEN status = 'done' THEN 'done' WHEN deadline IS NULL THEN 'undated'
            WHEN deadline < :now THEN 'late' ELSE 'upcoming' END AS bucket $source),
        ranked AS (SELECT *, row_number() OVER (PARTITION BY personal, bucket ORDER BY
            archived_at DESC, CASE WHEN bucket = 'upcoming' THEN deadline END, deadline DESC, id) AS pos
            FROM scoped)
        SELECT id, LEFT(title, 80) AS title, LEFT(course, 60) AS course, personal, status,
            archived_at IS NOT NULL AS archived,
            to_char(deadline AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS deadline
        FROM ranked WHERE pos <= CASE WHEN bucket IN ('upcoming','late') THEN 30 ELSE 15 END
        ORDER BY bucket, pos, id", $params);
    $counts = db_all("SELECT LEFT(course,60) AS course, COUNT(*) AS total,
        COUNT(*) FILTER (WHERE status = 'done') AS done, COUNT(*) FILTER (WHERE status = 'doing') AS doing,
        COUNT(*) FILTER (WHERE status <> 'done' AND deadline < :now) AS overdue
        $source WHERE archived_at IS NULL GROUP BY GROUPING SETS ((), (LEFT(course,60)))
        HAVING GROUPING(LEFT(course,60)) = 1 OR LEFT(course,60) IS NOT NULL ORDER BY course NULLS FIRST LIMIT 81", $params);
    $progress = array_shift($counts);
    unset($progress['course']);
    return ['tasks' => $tasks, 'progress' => $progress, 'progressByCourse' => $counts];
}
