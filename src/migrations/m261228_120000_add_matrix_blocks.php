<?php

namespace davidhellmann\primer\migrations;

use craft\db\Migration;
use davidhellmann\primer\elements\Preset;

/**
 * Presets hold Matrix blocks.
 */
class m261228_120000_add_matrix_blocks extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Preset::TABLE, 'matrixBlocks')) {
            $this->addColumn(Preset::TABLE, 'matrixBlocks', $this->json()->after('fieldUids'));
        }

        return true;
    }

    public function safeDown(): bool
    {
        if ($this->db->columnExists(Preset::TABLE, 'matrixBlocks')) {
            $this->dropColumn(Preset::TABLE, 'matrixBlocks');
        }

        return true;
    }
}
