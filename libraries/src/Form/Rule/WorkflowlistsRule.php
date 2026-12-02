<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Form\Rule;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Form rule: a workflow plugin cannot be both included in and excluded from a workflow.
 *
 * Set on the "workflows_included" and "workflows_excluded" parameters of a workflow
 * plugin. The error names the workflows that are in both lists.
 *
 * @since  __DEPLOY_VERSION__
 */
class WorkflowlistsRule extends FormRule implements DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * Method to test the value.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   mixed              $value    The form field value to validate.
     * @param   ?string            $group    The field name group control value.
     * @param   ?Registry          $input    An optional Registry object with the entire data set to validate against the entire form.
     * @param   ?Form              $form     The form object for which the field is being tested.
     *
     * @return  boolean  True if the value is valid.
     *
     * @throws  \UnexpectedValueException  Naming the workflows in both lists
     *
     * @since   __DEPLOY_VERSION__
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        if ($input === null) {
            return true;
        }

        $prefix   = $group ? $group . '.' : '';
        $included = ArrayHelper::toInteger(array_filter((array) $input->get($prefix . 'workflows_included', [])));
        $excluded = ArrayHelper::toInteger(array_filter((array) $input->get($prefix . 'workflows_excluded', [])));
        $both     = array_values(array_unique(array_intersect($included, $excluded)));

        if (empty($both)) {
            return true;
        }

        throw new \UnexpectedValueException(Text::sprintf('JWORKFLOW_WORKFLOWS_CONFLICT', implode(', ', $this->titles($both))));
    }

    /**
     * The titles of these workflows, for the message.
     *
     * @param   integer[]  $ids  Workflow IDs
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    private function titles(array $ids): array
    {
        try {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'title']))
                ->from($db->quoteName('#__workflows'))
                ->whereIn($db->quoteName('id'), $ids);

            $titles = [];

            foreach ($db->setQuery($query)->loadObjectList() as $workflow) {
                // Messages are shown as HTML; a workflow title has no filter of its own.
                $titles[] = htmlspecialchars(Text::_($workflow->title), ENT_QUOTES, 'UTF-8') . ' (' . (int) $workflow->id . ')';
            }

            return $titles ?: array_map('strval', $ids);
        } catch (\Exception) {
            return array_map('strval', $ids);
        }
    }
}
