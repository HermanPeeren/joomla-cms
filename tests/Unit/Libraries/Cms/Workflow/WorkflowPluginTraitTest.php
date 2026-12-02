<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Workflow
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Workflow;

use Joomla\CMS\Event\AbstractEvent;
use Joomla\CMS\Event\Workflow\WorkflowFunctionalityUsedEvent;
use Joomla\CMS\Workflow\WorkflowPluginTrait;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for the included / excluded workflows of WorkflowPluginTrait.
 *
 * @since  __DEPLOY_VERSION__
 */
class WorkflowPluginTraitTest extends UnitTestCase
{
    /**
     * Test data: included, excluded, workflow ID, expected result.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataWorkflows(): array
    {
        return [
            'no lists: any workflow'          => [[], [], 3, true],
            'no lists: unknown workflow'      => [[], [], 0, true],
            'included'                        => [[1, 2], [], 2, true],
            'not included'                    => [[1, 2], [], 3, false],
            'included as strings'             => [['1', '2'], [''], 2, true],
            'excluded'                        => [[], [3], 3, false],
            'not excluded'                    => [[], [3], 4, true],
            'in both lists: excluded'         => [[3], [3], 3, false],
            'only included: unknown workflow' => [[1], [], 0, false],
            'only excluded: unknown workflow' => [[], [1], 0, true],
        ];
    }

    /**
     * Tests checkIncludedAndExcludedWorkflows().
     *
     * @param   array    $included    Included workflows
     * @param   array    $excluded    Excluded workflows
     * @param   integer  $workflowId  The workflow ID
     * @param   boolean  $expected    The expected result
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataWorkflows')]
    public function testCheckIncludedAndExcludedWorkflows(array $included, array $excluded, int $workflowId, bool $expected): void
    {
        $this->assertSame($expected, $this->plugin($included, $excluded)->checkIncludedAndExcludedWorkflows($workflowId));
    }

    /**
     * Tests checkTransitionWorkflow(): the workflow of the transition decides.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckTransitionWorkflow(): void
    {
        $plugin = $this->plugin([2], []);

        $this->assertTrue($plugin->checkTransitionWorkflow((object) ['workflow_id' => 2]));
        $this->assertFalse($plugin->checkTransitionWorkflow((object) ['workflow_id' => 1]));
        $this->assertFalse($plugin->checkTransitionWorkflow((object) []));
        $this->assertFalse($plugin->checkTransitionWorkflow(null));
    }

    /**
     * Tests checkFunctionalityUsedWorkflow(): without a workflow the question is "in any
     * workflow", with one it is answered for that workflow.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckFunctionalityUsedWorkflow(): void
    {
        $plugin = $this->plugin([2], []);

        $this->assertTrue($plugin->checkFunctionalityUsedWorkflow($this->event([])));
        $this->assertTrue($plugin->checkFunctionalityUsedWorkflow($this->event(['workflowId' => 2])));
        $this->assertFalse($plugin->checkFunctionalityUsedWorkflow($this->event(['workflowId' => 1])));
    }

    /**
     * Items: without lists, no workflow needs to be looked up.
     *
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testItemChecksWithoutListsNeedNoLookup(): void
    {
        $plugin = $this->plugin([], []);

        $this->assertTrue($plugin->checkItemWorkflow('com_content.article', 5));
        $this->assertTrue($plugin->checkItemsWorkflow('com_content.article', [5, 6]));
        $this->assertTrue($plugin->checkAllWorkflowsOfExtension('com_content.article'));
    }

    /**
     * A plugin using the trait, with these parameters; the protected methods made public.
     *
     * @param   array  $included  Included workflows
     * @param   array  $excluded  Excluded workflows
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private function plugin(array $included, array $excluded): object
    {
        return new class (new Registry(['workflows_included' => $included, 'workflows_excluded' => $excluded])) {
            use WorkflowPluginTrait {
                checkIncludedAndExcludedWorkflows as public;
                checkTransitionWorkflow as public;
                checkFunctionalityUsedWorkflow as public;
                checkItemWorkflow as public;
                checkItemsWorkflow as public;
                checkAllWorkflowsOfExtension as public;
            }

            public function __construct(public Registry $params)
            {
            }
        };
    }

    /**
     * An onWorkflowFunctionalityUsed event.
     *
     * @param   array  $arguments  Extra arguments
     *
     * @return  AbstractEvent
     *
     * @since   __DEPLOY_VERSION__
     */
    private function event(array $arguments): AbstractEvent
    {
        return new WorkflowFunctionalityUsedEvent(
            'onWorkflowFunctionalityUsed',
            ['subject' => new \stdClass(), 'extension' => 'com_content.article', 'functionality' => 'core.state'] + $arguments
        );
    }
}
