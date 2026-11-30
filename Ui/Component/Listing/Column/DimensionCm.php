<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Ui\Component\Listing\Column;

use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Displays stored millimetres as centimetres in the grid.
 */
class DimensionCm extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }
        $field = (string) $this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item[$field])) {
                continue;
            }
            $item[$field] = round(((int) $item[$field]) / 10, 1);
        }

        return $dataSource;
    }
}
