import React, { useMemo, useState } from 'react';

import { createTranslator } from '@masilia-admin-kit/i18n';
import { Tabs } from '@masilia-admin-kit/Tabs';

import { ConfirmationTab } from './components/ConfirmationTab';
import { NotificationsTab } from './components/NotificationsTab';
import { QuestionsTab } from './components/QuestionsTab';
import { BuilderContext } from './hooks/useBuilder';
import { useDefinition } from './hooks/useDefinition';
import { DEFAULTS, DOMAIN } from './i18n/messages';
import { initialMode } from './lib/mode';
import { findProblems } from './lib/problems';
import type { KindInfo } from './types/catalog';
import type { Mode } from './types/mode';

interface FormBuilderProps {
    /** What the input holds: the JSON of the definition, or nothing */
    initial: string;
    catalog: KindInfo[];
    /** The configuration of the page picker */
    udw: Record<string, unknown>;
    /** Gets what the input must now hold */
    onChange: (json: string) => void;
}

/** The builder of a form: its questions and steps, what follows a submission, and who is told. It writes the definition as it is built. */
export function FormBuilder({ initial, catalog, udw, onChange }: FormBuilderProps): React.ReactElement {
    const t = useMemo(() => createTranslator(DEFAULTS, DOMAIN), []);
    const { definition, apply } = useDefinition(initial, onChange);
    const [tab, setTab] = useState('questions');
    const [selectedStep, setSelectedStep] = useState<string>(definition.steps[0].id);
    const [chosenMode, setMode] = useState<Mode>(initialMode(definition));
    const [openField, setOpenField] = useState<string | null>(null);

    const problems = useMemo(() => findProblems(definition, catalog), [definition, catalog]);
    // A simple form has a single step: a definition that has more (it was not built here) is shown as what it is, never with its steps hidden.
    const mode: Mode = chosenMode === 'simple' && definition.steps.length > 1 ? 'multi' : chosenMode;
    // A step that was deleted is no longer the one the next question goes to.
    const step = definition.steps.some((candidate) => candidate.id === selectedStep) ? selectedStep : definition.steps[0].id;
    const context = useMemo(() => ({ t, catalog, udw }), [t, catalog, udw]);

    return (
        <BuilderContext.Provider value={context}>
            <div className="masilia-fb">
                {problems.length > 0 ? (
                    <div className="masilia-fb-problems" role="status">
                        <strong>{t('builder.problems.title')}</strong>
                        <ul>
                            {problems.map((problem, index) => (
                                <li key={`${problem.key}-${problem.target}-${index}`}>{t(problem.key, problem.params)}</li>
                            ))}
                        </ul>
                    </div>
                ) : null}
                <Tabs
                    label={t('builder.tabs.label')}
                    active={tab}
                    onChange={setTab}
                    keepMounted
                    tabs={[
                        {
                            id: 'questions',
                            label: t('builder.tab.questions'),
                            content: (
                                <QuestionsTab
                                    definition={definition}
                                    apply={apply}
                                    mode={mode}
                                    onModeChange={setMode}
                                    selectedStep={step}
                                    onSelectStep={setSelectedStep}
                                    openField={openField}
                                    onOpenField={setOpenField}
                                    problems={problems}
                                />
                            ),
                        },
                        { id: 'confirmation', label: t('builder.tab.confirmation'), content: <ConfirmationTab definition={definition} apply={apply} /> },
                        { id: 'notifications', label: t('builder.tab.notifications'), content: <NotificationsTab definition={definition} apply={apply} /> },
                    ]}
                />
            </div>
        </BuilderContext.Provider>
    );
}
