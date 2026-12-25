import { BlockPreview } from '@wordpress/block-editor';
import { createBlocksFromInnerBlocksTemplate } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import {
	expandPatterns,
	getMissingBlockTypes,
	usesPatterns,
} from './templateBlocks';

export default function TemplateCard( {
	template,
	disabled,
	isSelected,
	onChoose,
} ) {
	const [ imageFailed, setImageFailed ] = useState( false );
	const [ isPreviewVisible, setPreviewVisible ] = useState( false );
	const [ , setAvailabilityRevision ] = useState( 0 );
	const previewElement = useRef( null );
	const { patterns, arePatternsReady } = useSelect( ( select ) => {
		const core = select( 'core' );

		return {
			patterns: core.getBlockPatterns(),
			arePatternsReady: core.hasFinishedResolution( 'getBlockPatterns' ),
		};
	}, [] );
	const isDisabled =
		disabled || ( ! arePatternsReady && usesPatterns( template.blocks ) );
	const missingBlockTypes = getMissingBlockTypes( template.blocks );
	const canPreview =
		isPreviewVisible &&
		! template.preview_disabled &&
		! missingBlockTypes.length;
	const previewBlocks = useMemo( () => {
		if ( ! canPreview ) {
			return [];
		}

		try {
			return expandPatterns(
				createBlocksFromInnerBlocksTemplate( template.blocks ),
				patterns ?? []
			);
		} catch {
			return null;
		}
	}, [ canPreview, patterns, template.blocks ] );
	const isUnavailable = ! previewBlocks || missingBlockTypes.length > 0;
	const unavailableMessage = missingBlockTypes.length
		? missingBlockTypes.join( ', ' )
		: __( 'Anteprima non disponibile', 'corsivo-layouts' );
	const statusId = `corsivo-layouts-${ template.id }-status`;
	let previewContent;

	useEffect( () => {
		setImageFailed( false );
	}, [ template.image ] );

	useEffect( () => {
		const element = previewElement.current;

		if ( ! element || typeof window.IntersectionObserver !== 'function' ) {
			setPreviewVisible( true );
			return undefined;
		}

		const observer = new window.IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					setPreviewVisible( true );
					observer.disconnect();
				}
			},
			{ rootMargin: '200px' }
		);

		observer.observe( element );

		return () => observer.disconnect();
	}, [] );

	const refreshAvailability = () => {
		setAvailabilityRevision( ( revision ) => revision + 1 );
	};

	const chooseTemplate = ( event ) => {
		if ( getMissingBlockTypes( template.blocks ).length ) {
			refreshAvailability();
			return;
		}

		onChoose( event );
	};

	if ( isUnavailable ) {
		previewContent = (
			<span className="corsivo-layouts-card-placeholder">
				{ __( 'Non disponibile', 'corsivo-layouts' ) }
			</span>
		);
	} else if ( template.image && ! imageFailed ) {
		previewContent = (
			<img
				src={ template.image }
				alt=""
				loading="lazy"
				decoding="async"
				referrerPolicy="no-referrer"
				onError={ () => setImageFailed( true ) }
			/>
		);
	} else if ( template.preview_disabled ) {
		previewContent = (
			<span className="corsivo-layouts-card-placeholder">
				{ __( 'Anteprima protetta', 'corsivo-layouts' ) }
			</span>
		);
	} else if ( ! isPreviewVisible ) {
		previewContent = null;
	} else {
		previewContent = (
			<BlockPreview blocks={ previewBlocks } viewportWidth={ 1200 } />
		);
	}

	return (
		<button
			type="button"
			className={ `corsivo-layouts-card${
				isSelected ? ' is-selected' : ''
			}${ isUnavailable ? ' is-unavailable' : '' }` }
			disabled={ isDisabled }
			aria-disabled={ isDisabled || isUnavailable }
			aria-pressed={ isSelected }
			aria-describedby={ isUnavailable ? statusId : undefined }
			onFocus={ refreshAvailability }
			onClick={ chooseTemplate }
		>
			<span
				ref={ previewElement }
				className="corsivo-layouts-card-preview"
				aria-hidden="true"
			>
				{ previewContent }
			</span>
			<span className="corsivo-layouts-card-name">{ template.name }</span>
			{ template.description && (
				<span className="corsivo-layouts-card-description">
					{ template.description }
				</span>
			) }
			{ isUnavailable && (
				<span id={ statusId } className="corsivo-layouts-card-status">
					{ missingBlockTypes.length > 0 && (
						<>
							{ __(
								'Blocchi non disponibili:',
								'corsivo-layouts'
							) }{ ' ' }
						</>
					) }
					{ unavailableMessage }
				</span>
			) }
		</button>
	);
}
