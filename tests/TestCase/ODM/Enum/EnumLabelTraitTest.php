<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Enum;

use Cake\TestSuite\TestCase;
use TestApp\Model\Enum\TraitLabeledStatus;

/**
 * Tests the EnumLabelTrait.
 */
class EnumLabelTraitTest extends TestCase
{
    /**
     * Test labels humanize the case name.
     *
     * @return void
     */
    public function testLabel(): void
    {
        $this->assertSame('Active', TraitLabeledStatus::Active->label());
        $this->assertSame('In Progress', TraitLabeledStatus::InProgress->label());
        $this->assertSame('On Hold', TraitLabeledStatus::OnHold->label());
    }
}
