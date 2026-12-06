CREATE TABLE masilia_form_submission (
    id INT AUTO_INCREMENT NOT NULL,
    content_id INT NOT NULL,
    field_definition_id INT NOT NULL,
    language_code VARCHAR(20) NOT NULL,
    version_no INT NOT NULL,
    siteaccess VARCHAR(64) NOT NULL,
    user_id INT DEFAULT NULL,
    created INT NOT NULL,
    INDEX masilia_form_submission_form_idx (content_id, field_definition_id, created),
    INDEX masilia_form_submission_created_idx (created),
    PRIMARY KEY(id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci` ENGINE = InnoDB;
-- masilia:sql-statement-separator
CREATE TABLE masilia_form_submission_answer (
    id INT AUTO_INCREMENT NOT NULL,
    submission_id INT NOT NULL,
    field_id VARCHAR(64) NOT NULL,
    kind VARCHAR(32) NOT NULL,
    label VARCHAR(255) NOT NULL,
    value LONGTEXT DEFAULT NULL,
    position INT NOT NULL,
    INDEX masilia_form_submission_answer_submission_idx (submission_id),
    PRIMARY KEY(id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci` ENGINE = InnoDB;
-- masilia:sql-statement-separator
ALTER TABLE masilia_form_submission_answer
    ADD CONSTRAINT masilia_form_submission_answer_submission_fk FOREIGN KEY (submission_id)
        REFERENCES masilia_form_submission (id) ON UPDATE CASCADE ON DELETE CASCADE;
