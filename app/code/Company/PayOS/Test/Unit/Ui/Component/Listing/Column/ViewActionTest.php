<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Ui\Component\Listing\Column;

use Company\PayOS\Ui\Component\Listing\Column\ViewAction;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ViewActionTest extends TestCase
{
    public function testPrepareDataSourceBuildsViewUrl(): void
    {
        $context = $this->createMock(ContextInterface::class);
        $factory = $this->createMock(UiComponentFactory::class);
        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())
            ->method('getUrl')
            ->with('company_payos/transaction/view', ['transaction_id' => 9])
            ->willReturn('http://admin/company_payos/transaction/view/transaction_id/9/');

        $column = new ViewAction(
            $context,
            $factory,
            $url,
            [],
            [
                'name' => 'actions',
                'config' => [
                    'viewUrlPath' => 'company_payos/transaction/view',
                    'urlEntityParamName' => 'transaction_id',
                ],
            ]
        );

        $result = $column->prepareDataSource(['data' => ['items' => [['transaction_id' => 9]]]]);

        $this->assertSame(
            'http://admin/company_payos/transaction/view/transaction_id/9/',
            $result['data']['items'][0]['actions']['view']['href']
        );
    }

    public function testPrepareDataSourceIgnoresRowsWithoutId(): void
    {
        $column = new ViewAction(
            $this->createMock(ContextInterface::class),
            $this->createMock(UiComponentFactory::class),
            $this->createMock(UrlInterface::class),
            [],
            ['name' => 'actions']
        );

        $items = [['order_code' => 1]];
        $result = $column->prepareDataSource(['data' => ['items' => $items]]);

        $this->assertSame($items, $result['data']['items']);
    }
}
