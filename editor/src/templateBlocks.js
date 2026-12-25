import { getBlockType, parse } from '@wordpress/blocks';

export function getMissingBlockTypes( blockTemplates ) {
	const missingBlockTypes = new Set();

	const inspectBlocks = ( blocks ) => {
		if ( ! Array.isArray( blocks ) ) {
			return;
		}

		blocks.forEach( ( block ) => {
			if ( ! Array.isArray( block ) || typeof block[ 0 ] !== 'string' ) {
				return;
			}

			if ( ! getBlockType( block[ 0 ] ) ) {
				missingBlockTypes.add( block[ 0 ] );
			}

			inspectBlocks( block[ 2 ] );
		} );
	};

	inspectBlocks( blockTemplates );

	return [ ...missingBlockTypes ];
}

export function usesPatterns( blockTemplates ) {
	return blockTemplates.some(
		( [ name, , innerBlocks = [] ] ) =>
			name === 'core/pattern' || usesPatterns( innerBlocks )
	);
}

function parsePattern( pattern ) {
	const blocks = parse( pattern.content );

	if ( blocks.length !== 1 ) {
		return blocks;
	}

	const [ { attributes, ...block } ] = blocks;

	return [
		{
			...block,
			attributes: {
				...attributes,
				metadata: {
					...attributes.metadata,
					categories: pattern.categories,
					patternName: pattern.name,
					name: attributes.metadata?.name || pattern.title,
				},
			},
		},
	];
}

export function expandPatterns( blocks, patterns, expandedSlugs = [] ) {
	return blocks.flatMap( ( block ) => {
		if ( block.name !== 'core/pattern' ) {
			return {
				...block,
				innerBlocks: expandPatterns(
					block.innerBlocks,
					patterns,
					expandedSlugs
				),
			};
		}

		const { slug } = block.attributes;
		const pattern = patterns.find( ( { name } ) => name === slug );

		if ( ! pattern || expandedSlugs.includes( slug ) ) {
			return block;
		}

		return expandPatterns( parsePattern( pattern ), patterns, [
			...expandedSlugs,
			slug,
		] );
	} );
}
