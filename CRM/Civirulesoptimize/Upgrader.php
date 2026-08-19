<?php

use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Install and upgrade steps.
 *
 * The extension owns exactly one table: the undo log. Every fix writes the
 * before-state of the rows it is about to change, so any repair applied from
 * the dashboard can be reversed afterwards — including by someone who was not
 * there when it was applied.
 */
class CRM_Civirulesoptimize_Upgrader extends CRM_Extension_Upgrader_Base {

  public function install(): void {
    CRM_Core_DAO::executeQuery("
      CREATE TABLE IF NOT EXISTS `civirulesoptimize_undo` (
        `id`            int unsigned NOT NULL AUTO_INCREMENT,
        `fixer`         varchar(64)  NOT NULL COMMENT 'Machine name of the fixer that applied the change',
        `check_name`    varchar(64)  NULL     COMMENT 'Check that reported the finding',
        `rule_id`       int unsigned NULL     COMMENT 'CiviRules rule the change belongs to',
        `rule_label`    varchar(255) NULL     COMMENT 'Label at the time of the change, kept for readability',
        `description`   text         NULL     COMMENT 'What was done, in the words shown to the user who confirmed it',
        `changes`       text         NOT NULL COMMENT 'JSON: rows changed, with their old and new values',
        `applied_date`  timestamp    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `applied_by`    int unsigned NULL     COMMENT 'FK to civicrm_contact of whoever pressed the button',
        `undone_date`   timestamp    NULL     DEFAULT NULL,
        `undone_by`     int unsigned NULL,
        PRIMARY KEY (`id`),
        INDEX `index_rule_id` (`rule_id`),
        INDEX `index_applied_date` (`applied_date`)
      ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
    ");
  }

  /**
   * The undo log outlives the extension on purpose.
   *
   * If someone uninstalls after applying fixes, the record of what was changed
   * is the only way back. Dropping it here would turn a reversible action into
   * an irreversible one at the worst possible moment.
   */
  public function uninstall(): void {
    CRM_Core_Session::setStatus(
      E::ts('The table civirulesoptimize_undo has been left in place: it records the changes made '
        . 'from the dashboard and is what you would need to reverse them. Drop it by hand once you '
        . 'are sure you no longer need it.'),
      E::ts('CiviRules Optimize'),
      'info'
    );
  }

}
