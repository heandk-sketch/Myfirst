( function () {
	'use strict';

	function updateMoveButtons( list ) {
		var items = Array.from( list.children );

		items.forEach( function ( item, index ) {
			item.querySelector( '.rq-move--up' ).disabled = 0 === index;
			item.querySelector( '.rq-move--down' ).disabled = index === items.length - 1;
			item.querySelectorAll( '.rq-item__scale span' ).forEach( function ( segment, segmentIndex ) {
				segment.classList.toggle( 'is-filled', segmentIndex <= index );
			} );
		} );
	}

	function clearResult( question ) {
		question.classList.remove( 'rq-question--checked', 'rq-question--correct' );
		question.querySelector( '.rq-feedback' ).textContent = '';
		question.querySelector( '.rq-correct-order' ).hidden = true;
		question.querySelector( '.rq-correct-order' ).replaceChildren();
		question.querySelector( '.rq-source' ).hidden = true;
		question.querySelectorAll( '.rq-item' ).forEach( function ( item ) {
			item.classList.remove( 'rq-item--correct-position' );
		} );
	}

	function checkAnswer( question, button ) {
		var formData = new FormData();
		var items = Array.from( question.querySelector( '.rq-items' ).children );
		var feedback = question.querySelector( '.rq-feedback' );
		var originalText = button.textContent;

		formData.append( 'action', 'rq_check_answer' );
		formData.append( 'nonce', rqQuiz.nonce );
		formData.append( 'question_key', question.dataset.questionKey );
		items.forEach( function ( item ) {
			formData.append( 'item_ids[]', item.dataset.itemId );
			item.querySelectorAll( '.rq-move' ).forEach( function ( moveButton ) {
				moveButton.disabled = true;
			} );
		} );

		button.disabled = true;
		button.textContent = rqQuiz.checking;
		feedback.textContent = '';

		window.fetch( rqQuiz.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		} )
			.then( function ( response ) {
				return response.json().then( function ( payload ) {
					if ( ! response.ok || ! payload.success ) {
						var message = payload.data && payload.data.message
							? payload.data.message
							: rqQuiz.requestError;
						throw new Error( message );
					}

					return payload.data;
				} );
			} )
			.then( function ( result ) {
				var correctOrder = question.querySelector( '.rq-correct-order' );

				items.forEach( function ( item, index ) {
					if ( result.correctOrder[ index ] && item.dataset.itemId === String( result.correctOrder[ index ].id ) ) {
						item.classList.add( 'rq-item--correct-position' );
					}
				} );

				result.correctOrder.forEach( function ( answer ) {
					var answerItem = document.createElement( 'li' );
					var rank = document.createElement( 'span' );
					var label = document.createElement( 'span' );
					var value = document.createElement( 'span' );
					var bar = document.createElement( 'span' );
					var barFill = document.createElement( 'span' );
					var answerIndex = result.correctOrder.indexOf( answer );

					answerItem.className = 'rq-correct-order__item';
					rank.className = 'rq-correct-order__rank';
					rank.textContent = String( answerIndex + 1 );
					label.className = 'rq-correct-order__label';
					label.textContent = answer.label;
					value.className = 'rq-correct-order__value';
					value.textContent = answer.value;
					bar.className = 'rq-correct-order__bar';
					barFill.style.width = String( ( ( answerIndex + 1 ) / items.length ) * 100 ) + '%';
					bar.appendChild( barFill );
					answerItem.append( rank, label, value, bar );
					correctOrder.appendChild( answerItem );
				} );

				correctOrder.hidden = false;
				if ( result.source ) {
					var source = question.querySelector( '.rq-source' );
					source.textContent = result.source;
					source.hidden = false;
				}
				question.classList.add( 'rq-question--checked' );
				if ( result.correctPositions === items.length ) {
					question.classList.add( 'rq-question--correct' );
					feedback.textContent = rqQuiz.correct;
				} else {
					feedback.textContent = rqQuiz.partial.replace( '%s', String( result.correctPositions ) );
				}
			} )
			.catch( function ( error ) {
				feedback.textContent = error.message || rqQuiz.requestError;
			} )
			.then( function () {
				button.disabled = false;
				button.textContent = originalText;
				updateMoveButtons( question.querySelector( '.rq-items' ) );
			} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.rq-quiz' ).forEach( function ( quiz ) {
			var questions = [];
			var previousButton = quiz.querySelector( '[data-rq-previous]' );
			var nextButton = quiz.querySelector( '[data-rq-next]' );
			var progress = quiz.querySelector( '.rq-question-progress' );
			var navigation = quiz.querySelector( '.rq-question-nav' );
			var generateForm = quiz.querySelector( '.rq-generate' );
			var randomButton = quiz.querySelector( '.rq-generate__random' );
			var activeQuestion = 0;

			if ( ! generateForm || ! randomButton || ! previousButton || ! nextButton || ! progress || ! navigation ) {
				return;
			}

			function showQuestion( index, moveFocus ) {
				activeQuestion = index;
				navigation.hidden = false;
				questions.forEach( function ( question, questionIndex ) {
					question.hidden = questionIndex !== activeQuestion;
					if ( questionIndex === activeQuestion ) {
						question.setAttribute( 'aria-current', 'step' );
					} else {
						question.removeAttribute( 'aria-current' );
					}
				} );
				progress.textContent = rqQuiz.progress
					.replace( '%1$s', String( activeQuestion + 1 ) )
					.replace( '%2$s', String( questions.length ) );
				previousButton.disabled = 0 === activeQuestion;
				nextButton.hidden = activeQuestion === questions.length - 1;
				if ( moveFocus ) {
					questions[ activeQuestion ].querySelector( 'h3' ).focus();
				}
			}

			previousButton.addEventListener( 'click', function () {
				if ( activeQuestion > 0 ) {
					showQuestion( activeQuestion - 1, true );
				}
			} );

			nextButton.addEventListener( 'click', function () {
				if ( activeQuestion < questions.length - 1 ) {
					showQuestion( activeQuestion + 1, true );
				}
			} );

			function initializeQuestion( question ) {
				var list = question.querySelector( '.rq-items' );
				var draggedItem = null;
				var activePointerId = null;
				var ghost = null;
				var dragOffset = { x: 0, y: 0 };

				updateMoveButtons( list );

				list.addEventListener( 'pointerdown', function ( event ) {
					var row = event.target.closest( '.rq-item' );
					var checkButton = question.querySelector( '.rq-check' );

					if ( ! row || ! event.isPrimary || 0 !== event.button || event.target.closest( 'button, a' ) || checkButton.disabled ||
						( event.pointerType === 'touch' && ! event.target.closest( '.rq-item__handle' ) ) ) {
						return;
					}

					list.querySelectorAll( '.rq-item--drop-target' ).forEach( function ( item ) {
						item.classList.remove( 'rq-item--drop-target' );
					} );
					if ( draggedItem ) {
						return;
					}

					draggedItem = row;
					activePointerId = event.pointerId;
					clearResult( question );

					var bounds = draggedItem.getBoundingClientRect();
					dragOffset = { x: event.clientX - bounds.left, y: event.clientY - bounds.top };
					ghost = draggedItem.cloneNode( true );
					ghost.classList.add( 'rq-item--ghost' );
					ghost.removeAttribute( 'data-item-id' );
					ghost.setAttribute( 'aria-hidden', 'true' );
					ghost.style.width = bounds.width + 'px';
					ghost.style.left = bounds.left + 'px';
					ghost.style.top = bounds.top + 'px';
					document.body.appendChild( ghost );

					draggedItem.classList.add( 'rq-item--dragging' );
					list.setPointerCapture( activePointerId );
					event.preventDefault();
				} );

				function moveWithAnimation( reference ) {
					var items = Array.prototype.slice.call( list.children );
					var before = items.map( function ( item ) {
						return item.getBoundingClientRect().top;
					} );

					list.insertBefore( draggedItem, reference );

					items.forEach( function ( item, index ) {
						var delta = before[ index ] - item.getBoundingClientRect().top;
						if ( ! delta || item === draggedItem ) {
							return;
						}
						item.style.transition = 'none';
						item.style.transform = 'translateY(' + delta + 'px)';
						item.getBoundingClientRect();
						item.style.transition = 'transform 0.18s ease';
						item.style.transform = '';
					} );
				}

				list.addEventListener( 'pointermove', function ( event ) {
					if ( ! draggedItem || event.pointerId !== activePointerId ) {
						return;
					}

					if ( ghost ) {
						ghost.style.left = ( event.clientX - dragOffset.x ) + 'px';
						ghost.style.top = ( event.clientY - dragOffset.y ) + 'px';
					}

					var target = document.elementFromPoint( event.clientX, event.clientY );
					var targetItem = target ? target.closest( '.rq-item' ) : null;

					if ( ! targetItem || targetItem === draggedItem || ! list.contains( targetItem ) ) {
						list.querySelectorAll( '.rq-item--drop-target' ).forEach( function ( item ) {
							item.classList.remove( 'rq-item--drop-target' );
						} );
						return;
					}

					list.querySelectorAll( '.rq-item--drop-target' ).forEach( function ( item ) {
						item.classList.remove( 'rq-item--drop-target' );
					} );
					targetItem.classList.add( 'rq-item--drop-target' );

					var targetBounds = targetItem.getBoundingClientRect();
					if ( event.clientY < targetBounds.top + targetBounds.height / 2 ) {
						moveWithAnimation( targetItem );
					} else {
						moveWithAnimation( targetItem.nextElementSibling );
					}
					updateMoveButtons( list );
				} );

				function finishDragging( event ) {
					if ( ! draggedItem || event.pointerId !== activePointerId ) {
						return;
					}

					draggedItem.classList.remove( 'rq-item--dragging' );
					if ( ghost ) {
						ghost.remove();
						ghost = null;
					}
					list.querySelectorAll( '.rq-item--drop-target' ).forEach( function ( item ) {
						item.classList.remove( 'rq-item--drop-target' );
					} );
					draggedItem = null;
					activePointerId = null;
					updateMoveButtons( list );
				}

				list.addEventListener( 'pointerup', finishDragging );
				list.addEventListener( 'pointercancel', finishDragging );
				list.addEventListener( 'lostpointercapture', finishDragging );

				list.addEventListener( 'click', function ( event ) {
					var icon = event.target.closest( '.rq-item__icon' );
					if ( icon ) {
						var expanded = icon.getAttribute( 'aria-pressed' ) === 'true';
						icon.setAttribute( 'aria-pressed', String( ! expanded ) );
						return;
					}

					var button = event.target.closest( '.rq-move' );

					if ( ! button || button.disabled ) {
						return;
					}

					var item = button.closest( '.rq-item' );
					var sibling = button.classList.contains( 'rq-move--up' )
						? item.previousElementSibling
						: item.nextElementSibling;

					if ( ! sibling ) {
						return;
					}

					clearResult( question );

					if ( button.classList.contains( 'rq-move--up' ) ) {
						list.insertBefore( item, sibling );
					} else {
						list.insertBefore( sibling, item );
					}

					updateMoveButtons( list );
				} );

				question.querySelector( '.rq-check' ).addEventListener( 'click', function ( event ) {
					clearResult( question );
					checkAnswer( question, event.currentTarget );
				} );
			}

			function generateQuestion( moveFocus ) {
				var button = generateForm.querySelector( '.rq-generate__button' );
				var feedback = generateForm.querySelector( '.rq-generate__feedback' );
				if ( button.disabled ) {
					return;
				}
				var formData = new FormData( generateForm );
				formData.append( 'action', 'rq_generate_country_question' );
				formData.append( 'nonce', rqQuiz.generateNonce );
				button.disabled = true;
				randomButton.disabled = true;
				feedback.textContent = '';

				window.fetch( rqQuiz.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				} )
					.then( function ( response ) {
						return response.json().then( function ( payload ) {
							if ( ! response.ok || ! payload.success ) {
								throw new Error( payload.data && payload.data.message ? payload.data.message : rqQuiz.generateError );
							}
							return payload.data;
						} );
					} )
					.then( function ( result ) {
						var template = document.createElement( 'template' );
						template.innerHTML = result.html.trim();
						var question = template.content.firstElementChild;
						if ( ! question || ! question.classList.contains( 'rq-question' ) ) {
							throw new Error( rqQuiz.generateError );
						}
						quiz.insertBefore( question, navigation );
						questions.push( question );
						initializeQuestion( question );
						showQuestion( questions.length - 1, moveFocus );
					} )
					.catch( function ( error ) {
						feedback.textContent = error.message || rqQuiz.generateError;
					} )
					.then( function () {
						button.disabled = false;
						randomButton.disabled = false;
					} );
			}

			var categorySelect = generateForm.querySelector( 'select[name="statistic"]' );

			function selectRandomCategory() {
				var categories = Array.from( categorySelect.options ).filter( function ( option ) {
					return option.value && ! option.disabled && ! option.parentElement.disabled;
				} );
				if ( categories.length ) {
					categorySelect.value = categories[ Math.floor( Math.random() * categories.length ) ].value;
				}
			}

			generateForm.hidden = false;
			generateForm.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				generateQuestion( true );
			} );
			randomButton.addEventListener( 'click', function () {
				selectRandomCategory();
				generateQuestion( true );
			} );
			selectRandomCategory();
			generateQuestion( false );
		} );
	} );
}() );
