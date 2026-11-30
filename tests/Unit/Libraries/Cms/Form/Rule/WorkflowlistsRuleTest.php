<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Rule\WorkflowlistsRule;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for WorkflowlistsRule.
 *
 * @since  __DEPLOY_VERSION__
 */
class WorkflowlistsRuleTest extends UnitTestCase
{
    /**
     * The language before the test.
     *
     * @var    ?Language
     * @since  __DEPLOY_VERSION__
     */
    private ?Language $language = null;

    /**
     * The error message is a language string: give the test a language that returns its keys.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->language = Factory::$language;

        $language = $this->createMock(Language::class);
        $language->method('_')->willReturnArgument(0);

        Factory::$language = $language;
    }

    /**
     * Restores the language.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    /**
     * Test data for the testRule method
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataTest(): array
    {
        return [
            'both empty'           => [true, [], []],
            'only included'        => [true, [1, 2], []],
            'only excluded'        => [true, [], [3]],
            'disjoint'             => [true, [1, 2], [3, 4]],
            'empty values ignored' => [true, ['', '0'], ['', '0']],
            'overlap'              => [false, [1, 2], [2, 3]],
            'overlap as strings'   => [false, ['5'], [5]],
        ];
    }

    /**
     * Tests the WorkflowlistsRule::test method.
     *
     * @param   bool   $expected  True when the lists are valid
     * @param   array  $included  The included workflows
     * @param   array  $excluded  The excluded workflows
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataTest')]
    public function testRule(bool $expected, array $included, array $excluded): void
    {
        $element = new \SimpleXMLElement('<field name="workflows_included" type="workflows" validate="workflowlists" />');
        $input   = new Registry(['params' => ['workflows_included' => $included, 'workflows_excluded' => $excluded]]);

        if (!$expected) {
            $this->expectException(\UnexpectedValueException::class);
        }

        $this->assertTrue((new WorkflowlistsRule())->test($element, $included, 'params', $input));
    }

    /**
     * Without the whole data set there is nothing to compare.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testWithoutInput(): void
    {
        $element = new \SimpleXMLElement('<field name="workflows_included" type="workflows" validate="workflowlists" />');

        $this->assertTrue((new WorkflowlistsRule())->test($element, [1]));
    }
}
