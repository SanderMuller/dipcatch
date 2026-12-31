import { Fragment } from 'react';
import type { ReactElement } from 'react';
import type { TitleWord } from '@/types/add-shop';

/** A title with the words marked that the title beside it lacks, from `App\Support\TitleDiff::marks()`. */
export function TitleDiff({ words, 'data-test': test }: { words: TitleWord[]; 'data-test'?: string | undefined }): ReactElement {
    return (
        <span data-test={test}>
            {words.map((word, index) => (
                // The words of one title keep their order, and one can occur twice.
                <Fragment key={index}>
                    {index > 0 && ' '}
                    {word.differs
                        ? <mark className="rounded-sm bg-amber-200/80 px-0.5 text-inherit underline decoration-amber-600 decoration-2 underline-offset-2 dark:bg-amber-400/30 dark:decoration-amber-400" data-test="title-diff-word">{word.text}</mark>
                        : word.text}
                </Fragment>
            ))}
        </span>
    );
}
