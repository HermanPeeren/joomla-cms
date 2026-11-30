<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Form\Field;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A list of all workflows, of all components: "Basic Workflow (Articles, 1)".
 *
 * Used for the "Included Workflows" and "Excluded Workflows" parameters of workflow
 * plugins. Unpublished workflows are listed too; trashed ones are not.
 *
 * @since  __DEPLOY_VERSION__
 */
class WorkflowsField extends ListField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    protected $type = 'Workflows';

    /**
     * Method to get the field options.
     *
     * @return  object[]  The field option objects.
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getOptions()
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'extension', 'published']))
            ->from($db->quoteName('#__workflows'))
            ->where($db->quoteName('published') . ' >= 0')
            ->order($db->quoteName(['extension', 'ordering', 'title']));

        $options = [];

        foreach ($db->setQuery($query)->loadObjectList() as $workflow) {
            $text = Text::sprintf(
                'JWORKFLOW_WORKFLOW_OPTION',
                Text::_($workflow->title),
                $this->extensionTitle($workflow->extension),
                (int) $workflow->id
            );

            if ((int) $workflow->published === 0) {
                $text .= ' [' . Text::_('JUNPUBLISHED') . ']';
            }

            $options[] = HTMLHelper::_('select.option', (string) (int) $workflow->id, $text);
        }

        return array_merge(parent::getOptions(), $options);
    }

    /**
     * The title of a workflow's extension: "com_content.article" → "Articles".
     *
     * @param   string  $extension  The extension and section
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function extensionTitle(string $extension): string
    {
        $parts = explode('.', $extension);
        $key   = strtoupper($parts[0]) . (isset($parts[1]) ? '_' . strtoupper($parts[1]) . 'S' : '');
        $text  = Text::_($key);

        return $text !== $key ? $text : $extension;
    }
}
