SET NAMES utf8mb4;

INSERT INTO school_years (year) VALUES
    (YEAR(CURDATE()) - 4), (YEAR(CURDATE()) - 3), (YEAR(CURDATE()) - 2), (YEAR(CURDATE()) - 1);

INSERT INTO school_terms (year, term, starts_on, ends_on)
    SELECT y.year, t.term, CONCAT(y.year, t.starts), CONCAT(y.year, t.ends)
    FROM (SELECT YEAR(CURDATE()) - 4 AS year UNION SELECT YEAR(CURDATE()) - 3 UNION SELECT YEAR(CURDATE()) - 2 UNION SELECT YEAR(CURDATE()) - 1) y
    CROSS JOIN (SELECT 1 AS term, '-01-02' AS starts, '-04-10' AS ends UNION SELECT 2, '-05-02', '-08-07' UNION SELECT 3, '-09-01', '-12-04') t;

INSERT INTO class_students (year, student_id, class_id) VALUES
    (YEAR(CURDATE()) - 4, 5, 1), (YEAR(CURDATE()) - 3, 5, 3), (YEAR(CURDATE()) - 2, 5, 5), (YEAR(CURDATE()) - 1, 5, 7),
    (YEAR(CURDATE()) - 4, 9, 1), (YEAR(CURDATE()) - 3, 9, 3), (YEAR(CURDATE()) - 2, 9, 5), (YEAR(CURDATE()) - 1, 9, 7),
    (YEAR(CURDATE()) - 3, 10, 2), (YEAR(CURDATE()) - 2, 10, 4), (YEAR(CURDATE()) - 1, 10, 6),
    (YEAR(CURDATE()) - 1, 11, 1);

INSERT INTO class_teachers (year, class_id, teacher_id) VALUES
    (YEAR(CURDATE()) - 4, 1, 13),
    (YEAR(CURDATE()) - 3, 3, 6), (YEAR(CURDATE()) - 3, 2, 3),
    (YEAR(CURDATE()) - 2, 5, 12), (YEAR(CURDATE()) - 2, 4, 13),
    (YEAR(CURDATE()) - 1, 7, 3), (YEAR(CURDATE()) - 1, 6, 6), (YEAR(CURDATE()) - 1, 1, 13),
    (YEAR(CURDATE()), 3, 13);

INSERT IGNORE INTO marks (student_id, subject_id, year, term, mark, entered_by)
    SELECT cs.student_id, ss.id, cs.year, t.term,
           IF(cs.student_id = 10 AND cs.year = YEAR(CURDATE()) - 2 AND t.term = 2 AND ss.id = 4, NULL,
              45 + MOD(cs.student_id * 37 + ss.id * 13 + cs.year * 7 + t.term * 11, 52)),
           ct.teacher_id
    FROM class_students cs
    JOIN classes c ON c.id = cs.class_id
    JOIN grades g ON g.id = c.grade_id
    JOIN stages s ON g.sort_order BETWEEN s.first_grade AND s.last_grade
    JOIN stage_subjects ss ON ss.stage_id = s.id
    JOIN school_terms t ON t.year = cs.year
    LEFT JOIN class_teachers ct ON ct.year = cs.year AND ct.class_id = cs.class_id
    WHERE cs.year < YEAR(CURDATE()) OR t.term <= 2 OR (t.term = 3 AND cs.class_id = 9 AND cs.student_id = 5);

INSERT IGNORE INTO term_comments (student_id, year, term, comment, written_by)
    SELECT cs.student_id, cs.year, t.term,
           ELT(1 + MOD(cs.student_id + t.term + cs.year, 3),
               'A solid term with steady effort in every subject. Keep revising regularly.',
               'Good progress this term. More practice in the weaker subjects will lift the average further.',
               'Excellent work and a positive attitude in class. Keep up the high standard.'),
           ct.teacher_id
    FROM class_students cs
    JOIN school_terms t ON t.year = cs.year
    LEFT JOIN class_teachers ct ON ct.year = cs.year AND ct.class_id = cs.class_id
    WHERE cs.year < YEAR(CURDATE()) OR t.term <= 2;

INSERT INTO term_publications (year, class_id, term, published_by, published_at)
    SELECT DISTINCT cs.year, cs.class_id, t.term, ct.teacher_id, t.ends_on + INTERVAL 7 DAY
    FROM class_students cs
    JOIN school_terms t ON t.year = cs.year
    LEFT JOIN class_teachers ct ON ct.year = cs.year AND ct.class_id = cs.class_id
    WHERE cs.year < YEAR(CURDATE()) OR t.term <= 2;
