<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2020 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Workflow;

use Joomla\CMS\Form\Form;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Trait for component workflow plugins.
 *
 * @since  4.0.0
 */
trait WorkflowPluginTrait
{
    /**
     * Add different parameter options to the transition view, we need when executing the transition
     *
     * @param   Form      $form The form
     * @param   \stdClass $data The data
     *
     * @return  boolean|\stdClass
     *
     * @since   4.0.0
     */
    protected function enhanceWorkflowTransitionForm(Form $form, $data)
    {
        $workflow_id = (int) ($data->workflow_id ?? $form->getValue('workflow_id'));

        $workflow = $this->getWorkflow($workflow_id);

        if (
            empty($workflow->id)
            || !$this->isSupported($workflow->extension)
            || !$this->checkIncludedAndExcludedWorkflows((int) $workflow->id)
        ) {
            return false;
        }

        // Load XML file from "parent" plugin
        $path = \dirname((new \ReflectionClass(static::class))->getFileName());

        if (!is_file($path . '/forms/action.xml')) {
            $path = JPATH_PLUGINS . '/' . $this->_type . '/' . $this->_name;
        }

        if (is_file($path . '/forms/action.xml')) {
            $form->loadFile($path . '/forms/action.xml');
        }

        return $workflow;
    }

    /**
     * Get the workflow for a given ID
     *
     * @param   ?int  $workflowId ID of the workflow
     *
     * @return  \stdClass|boolean  Object on success, false on failure.
     *
     * @since   4.0.0
     */
    protected function getWorkflow(?int $workflowId = null)
    {
        $app        = $this->getApplication() ?? $this->app;
        $workflowId = !empty($workflowId) ? $workflowId : $app->getInput()->getInt('workflow_id');

        if (\is_array($workflowId)) {
            return false;
        }

        return $app->bootComponent('com_workflow')
            ->getMVCFactory()
            ->createModel('Workflow', 'Administrator', ['ignore_request' => true])
            ->getItem($workflowId);
    }

    /**
     * Check if the current plugin should execute workflow related activities
     *
     * @param   string $context Context to check
     *
     * @return  boolean
     *
     * @since   4.0.0
     */
    protected function isSupported($context)
    {
        return false;
    }

    /**
     * Check if the context is listed in the allowed of forbidden lists and return the result.
     *
     * @param   string $context Context to check
     *
     * @return  boolean
     */
    protected function checkAllowedAndForbiddenlist($context)
    {
        $allowedlist   = array_filter((array) $this->params->get('allowedlist', []));
        $forbiddenlist = array_filter((array) $this->params->get('forbiddenlist', []));

        if (!empty($allowedlist)) {
            foreach ($allowedlist as $allowed) {
                if ($context === $allowed) {
                    return true;
                }
            }

            return false;
        }

        foreach ($forbiddenlist as $forbidden) {
            if ($context === $forbidden) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if the plugin works in this workflow, by the plugin parameters
     * "workflows_included" and "workflows_excluded" (lists of workflow IDs).
     *
     * Both empty: all workflows. Included not empty: only those. Excluded: never those.
     * A workflow in both lists (which the Workflowlists form rule refuses) is excluded.
     *
     * @param   integer  $workflowId  The workflow ID
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function checkIncludedAndExcludedWorkflows(int $workflowId): bool
    {
        if ($workflowId <= 0) {
            return false;
        }

        $included = ArrayHelper::toInteger(array_filter((array) $this->params->get('workflows_included', [])));
        $excluded = ArrayHelper::toInteger(array_filter((array) $this->params->get('workflows_excluded', [])));

        if (\in_array($workflowId, $excluded, true)) {
            return false;
        }

        return empty($included) || \in_array($workflowId, $included, true);
    }

    /**
     * Check if the plugin works in the workflow of a transition, as passed by the
     * onWorkflowBeforeTransition and onWorkflowAfterTransition events.
     *
     * @param   object  $transition  The transition
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function checkTransitionWorkflow($transition): bool
    {
        return \is_object($transition)
            && isset($transition->workflow_id)
            && $this->checkIncludedAndExcludedWorkflows((int) $transition->workflow_id);
    }

    /**
     * Check if the context supports a specific functionality.
     *
     * @param   string  $context       Context to check
     * @param   string  $functionality The functionality
     *
     * @return  boolean
     */
    protected function checkExtensionSupport($context, $functionality)
    {
        $parts = explode('.', $context);

        $component = ($this->getApplication() ?? $this->app)->bootComponent($parts[0]);

        if (
            !$component instanceof WorkflowServiceInterface
            || !$component->isWorkflowActive($context)
            || !$component->supportFunctionality($functionality, $context)
        ) {
            return false;
        }

        return true;
    }
}
