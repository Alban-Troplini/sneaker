/**
 * Trova nelle pagine i testi italiani fuori da `t`, `tn` e `rich`: chi lavora in
 * un'altra lingua li vedrebbe in italiano. Parte con `npm run check`.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';

const root = fileURLToPath(new URL('../resources/js/', import.meta.url));

/** Generati, solo per lo sviluppo, o del kit di partenza e mai usati. */
const IGNORED = [
    /^(actions|routes|wayfinder|types)\//,
    /^(app|pages\/componenti)\.tsx$/,
    /^components\/(app-header|alert-error)\.tsx$/,
];

/** Tappa 17: file ancora da tradurre. Si tolgono da qui sessione per sessione. */
const PENDING = JSON.parse(
    readFileSync(new URL('./pending-texts.json', import.meta.url), 'utf8'),
).js;

/** Attributi e proprietà il cui valore si legge sempre sullo schermo. */
const VISIBLE =
    /^(title|label|header|description|hint|placeholder|alt|caption|detail|action|unit|empty|emptyText|\w+Label|aria-label|aria-description|aria-valuetext)$/;

/** Attributi che non si leggono mai. */
const HIDDEN = /^(className|class|style|key|id|name|type|href|d|viewBox)$/;

const TRANSLATORS = new Set(['t', 'tn', 'rich']);
const NOT_TEXT = new Set([
    'cn',
    'cva',
    'clsx',
    'Error',
    'console.warn',
    'console.error',
]);
/** Metodi con un selettore, non con un testo. */
const SELECTORS = /\.(closest|matches|querySelector(All)?)$/;

const letters = /\p{L}{2,}/u;
/** Una maiuscola seguita da minuscole, oppure due parole vicine. */
const sentence = /^[\s"“(]*\p{Lu}[\p{Ll}’']|[\p{Ll}’']{2,},? [\p{L}]/u;

/** @returns {{ node: ts.Node, text: string }[]} */
export function looseTexts(source) {
    const found = [];

    const visit = (node, visible) => {
        if (
            ts.isImportDeclaration(node) ||
            ts.isExportDeclaration(node) ||
            ts.isTypeNode(node) ||
            ts.isTypeAliasDeclaration(node) ||
            ts.isInterfaceDeclaration(node)
        ) {
            return;
        }

        if (ts.isCallExpression(node) || ts.isNewExpression(node)) {
            const name = node.expression.getText(source);

            if (NOT_TEXT.has(name) || SELECTORS.test(name)) {
                return;
            }

            if (TRANSLATORS.has(name)) {
                const [text, ...others] = node.arguments;

                if (!text || !ts.isStringLiteral(text)) {
                    found.push({
                        node,
                        text: 'il testo va scritto per intero',
                    });
                }

                others.forEach((other) => visit(other, false));

                return;
            }

            // Gli argomenti di una funzione non sono di per sé testo.
            visible = false;
        }

        if (ts.isJsxText(node)) {
            if (letters.test(node.text)) {
                found.push({ node, text: node.text.trim() });
            }

            return;
        }

        if (ts.isJsxAttribute(node)) {
            const name = node.name.getText(source);

            if (!HIDDEN.test(name) && node.initializer) {
                visit(node.initializer, VISIBLE.test(name));
            }

            return;
        }

        if (ts.isJsxExpression(node)) {
            const inside =
                ts.isJsxElement(node.parent) || ts.isJsxFragment(node.parent);
            if (node.expression) {
                visit(node.expression, visible || inside);
            }

            return;
        }

        if (ts.isPropertyAssignment(node)) {
            const name = node.name.getText(source).replace(/['"]/g, '');
            if (!HIDDEN.test(name)) {
                visit(node.initializer, VISIBLE.test(name));
            }

            return;
        }

        if (ts.isConditionalExpression(node)) {
            visit(node.condition, false);
            visit(node.whenTrue, visible);
            visit(node.whenFalse, visible);

            return;
        }

        if (ts.isBinaryExpression(node)) {
            const kind = node.operatorToken.kind;

            // Un confronto con un valore: `event.key === 'Enter'`.
            if (
                kind === ts.SyntaxKind.EqualsEqualsEqualsToken ||
                kind === ts.SyntaxKind.ExclamationEqualsEqualsToken
            ) {
                [node.left, node.right]
                    .filter((side) => !ts.isStringLiteral(side))
                    .forEach((side) => visit(side, false));

                return;
            }

            const joins =
                kind === ts.SyntaxKind.PlusToken ||
                kind === ts.SyntaxKind.QuestionQuestionToken ||
                kind === ts.SyntaxKind.BarBarToken;
            visit(node.left, joins && visible);
            visit(
                node.right,
                (joins || kind === ts.SyntaxKind.AmpersandAmpersandToken) &&
                    visible,
            );

            return;
        }

        if (ts.isJsxOpeningLikeElement(node) || ts.isFunctionLike(node)) {
            ts.forEachChild(node, (child) => visit(child, false));

            return;
        }

        if (
            ts.isStringLiteral(node) ||
            ts.isNoSubstitutionTemplateLiteral(node)
        ) {
            if (
                sentence.test(node.text) ||
                (visible && letters.test(node.text))
            ) {
                found.push({ node, text: node.text });
            }

            return;
        }

        if (ts.isTemplateExpression(node)) {
            const fixed = [
                node.head.text,
                ...node.templateSpans.map(({ literal }) => literal.text),
            ].join('…');

            if (sentence.test(fixed) || (visible && letters.test(fixed))) {
                found.push({ node, text: fixed });
            }

            node.templateSpans.forEach(({ expression }) =>
                visit(expression, false),
            );

            return;
        }

        ts.forEachChild(node, (child) => visit(child, visible));
    };

    visit(source, false);

    return found;
}

export function parse(path) {
    return ts.createSourceFile(
        path,
        readFileSync(path, 'utf8'),
        ts.ScriptTarget.Latest,
        true,
        path.endsWith('x') ? ts.ScriptKind.TSX : ts.ScriptKind.TS,
    );
}

function main() {
    const files = readdirSync(root, { recursive: true, encoding: 'utf8' })
        .filter((file) => /\.tsx?$/.test(file))
        .map((file) => relative(root, join(root, file)).replaceAll('\\', '/'))
        .filter((file) => !IGNORED.some((pattern) => pattern.test(file)))
        .sort();
    const count = (file) => looseTexts(parse(join(root, file)));

    if (process.argv.includes('--pending')) {
        // L'elenco dei file che oggi hanno ancora testi da tradurre.
        console.log(
            JSON.stringify(
                files.filter((file) => count(file).length > 0),
                null,
                4,
            ),
        );

        return;
    }

    let problems = 0;

    for (const file of files.filter((name) => !PENDING.includes(name))) {
        const source = parse(join(root, file));

        for (const { node, text } of looseTexts(source)) {
            const { line } = source.getLineAndCharacterOfPosition(
                node.getStart(source),
            );
            console.error(`resources/js/${file}:${line + 1}  ${text}`);
            problems++;
        }
    }

    const done = PENDING.filter(
        (file) => !files.includes(file) || count(file).length === 0,
    );

    for (const file of done) {
        console.error(`${file}: già tradotto, va tolto da pending-texts.json`);
        problems++;
    }

    if (problems > 0) {
        console.error(`\n${problems} testi fuori dalle traduzioni.`);
        process.exit(1);
    }

    console.log(
        `pass: testi tutti traducibili (${PENDING.length} file ancora da fare)`,
    );
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
