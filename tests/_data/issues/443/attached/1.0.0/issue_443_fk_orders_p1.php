<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_443_fk_orders_p1', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'options' => [
                'PARTITION_OF'    => 'issue_443_fk_orders',
                'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)',
            ],
        ]);
    }
};
