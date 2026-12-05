-- Archive active scouts who have passed the section age ceiling.
-- Run on kalutar1_info only. Review the SELECT, then run the UPDATE.
--
-- Supipi, Singithi, Cub, Scout (Junior Scout and Senior Scout): 18 completed years.
-- Rover: 26 completed years.
-- Already archived scouts (inactive, transferred, aged out, left, or sc_status = 0) are left as they are.
-- An administrator can still archive or restore any scout from the scout profile.

-- 1. Find them first.
SELECT
    sc_RegNo,
    sc_firstName,
    sc_lastName,
    sc_Section,
    sc_DOB,
    TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) AS age_years,
    CASE
        WHEN LOWER(sc_Section) LIKE '%rover%' THEN 26
        ELSE 18
    END AS archive_at
FROM scout
WHERE COALESCE(membership_status, 'active') = 'active'
  AND COALESCE(sc_status, 1) = 1
  AND sc_DOB IS NOT NULL
  AND sc_DOB > '1900-01-01'
  AND (
        (LOWER(sc_Section) LIKE '%rover%' AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 26)
        OR (
            LOWER(sc_Section) NOT LIKE '%rover%'
            AND (
                LOWER(sc_Section) LIKE '%supipi%'
                OR LOWER(sc_Section) LIKE '%singithi%'
                OR LOWER(sc_Section) LIKE '%cub%'
                OR LOWER(sc_Section) LIKE '%scout%'
            )
            AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 18
        )
      )
ORDER BY sc_Section, sc_DOB;

-- 2. Archive the same rows: Aged out, off the active roll, archive time set once.
UPDATE scout
SET membership_status = 'aged_out',
    sc_status = 0,
    archived_at = COALESCE(archived_at, NOW()),
    sc_updatedBy = 'integrity'
WHERE COALESCE(membership_status, 'active') = 'active'
  AND COALESCE(sc_status, 1) = 1
  AND sc_DOB IS NOT NULL
  AND sc_DOB > '1900-01-01'
  AND (
        (LOWER(sc_Section) LIKE '%rover%' AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 26)
        OR (
            LOWER(sc_Section) NOT LIKE '%rover%'
            AND (
                LOWER(sc_Section) LIKE '%supipi%'
                OR LOWER(sc_Section) LIKE '%singithi%'
                OR LOWER(sc_Section) LIKE '%cub%'
                OR LOWER(sc_Section) LIKE '%scout%'
            )
            AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 18
        )
      );
