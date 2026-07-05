/*!
 * [VersoBit] Responsive Slider
 * Small, dependency-free slider runtime for the XenForo responsive slider add-on.
 */
(function ()
{
	'use strict';

	var sliderId = 0;
	var swipeThreshold = 42;

	function onReady(callback)
	{
		if (document.readyState === 'loading')
		{
			document.addEventListener('DOMContentLoaded', callback);
		}
		else
		{
			callback();
		}
	}

	function toArray(list)
	{
		return Array.prototype.slice.call(list);
	}

	function dataBool(element, name, fallback)
	{
		var value = element.getAttribute(name);
		if (value === null)
		{
			return fallback;
		}

		return value === '1' || value === 'true';
	}

	function dataInt(element, name, fallback, min)
	{
		var value = parseInt(element.getAttribute(name), 10);
		if (isNaN(value))
		{
			value = fallback;
		}

		return Math.max(min || 0, value);
	}

	function hasReducedMotion()
	{
		return window.matchMedia
			&& window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	}

	function shuffle(slides, parent)
	{
		var i, j, temp;

		for (i = slides.length - 1; i > 0; i--)
		{
			j = Math.floor(Math.random() * (i + 1));
			temp = slides[i];
			slides[i] = slides[j];
			slides[j] = temp;
		}

		for (i = 0; i < slides.length; i++)
		{
			parent.appendChild(slides[i]);
		}
	}

	function setActiveClass(element, activeClass, isActive)
	{
		if (isActive)
		{
			element.classList.add(activeClass);
		}
		else
		{
			element.classList.remove(activeClass);
		}
	}

	function createButton(className, label)
	{
		var button = document.createElement('button');

		button.type = 'button';
		button.className = className;
		button.setAttribute('aria-label', label);
		button.appendChild(document.createTextNode(label));

		return button;
	}

	function initImageAverageHeight(slider, container)
	{
		if (slider.getAttribute('data-height-mode') !== 'image-average')
		{
			return;
		}

		var images = toArray(slider.querySelectorAll('img'));
		var scheduled = false;

		if (!images.length)
		{
			return;
		}

		function scheduleUpdate()
		{
			if (scheduled)
			{
				return;
			}

			scheduled = true;
			if (window.requestAnimationFrame)
			{
				window.requestAnimationFrame(updateHeight);
			}
			else
			{
				window.setTimeout(updateHeight, 0);
			}
		}

		function updateHeight()
		{
			var totalHeight = 0;
			var count = 0;

			scheduled = false;

			for (var i = 0; i < images.length; i++)
			{
				var image = images[i];
				var width = image.naturalWidth || parseInt(image.getAttribute('width'), 10) || 0;
				var height = image.naturalHeight || parseInt(image.getAttribute('height'), 10) || 0;

				if (width < 120 || height < 80)
				{
					continue;
				}

				totalHeight += height / width * 1000;
				count++;
			}

			if (!count)
			{
				return;
			}

			container.style.setProperty('--vbRespSlider-slideAspectRatio', '1000 / ' + Math.round(totalHeight / count));
		}

		for (var i = 0; i < images.length; i++)
		{
			if (!images[i].complete)
			{
				images[i].addEventListener('load', scheduleUpdate, { once: true });
			}
		}

		scheduleUpdate();
		window.setTimeout(scheduleUpdate, 500);
		window.setTimeout(scheduleUpdate, 1600);
	}

	function initSlider(slider)
	{
		if (slider.getAttribute('data-vb-slider-ready') === '1')
		{
			return;
		}

		var container = slider.parentNode;
		var slides = toArray(slider.children);
		var slideCount = slides.length;

		if (!container || slideCount < 2)
		{
			return;
		}

		var reducedMotion = hasReducedMotion();
		var speed = reducedMotion ? 0 : dataInt(slider, 'data-speed', 500, 0);
		var timeout = dataInt(slider, 'data-timeout', 4000, 500);
		var auto = !reducedMotion && dataBool(slider, 'data-auto', true);
		var pause = dataBool(slider, 'data-pause', true);
		var random = dataBool(slider, 'data-random', false);
		var swipe = dataBool(slider, 'data-swipe', true);
		var index = 0;
		var timer = 0;
		var paused = false;
		var startX = 0;
		var startY = 0;
		var suppressClick = false;
		var dots = [];
		var namespace = 'vbRespSlider-' + (++sliderId);

		if (timeout < speed + 120)
		{
			timeout = speed + 120;
		}

		if (random)
		{
			shuffle(slides, slider);
			slides = toArray(slider.children);
		}

		slider.setAttribute('data-vb-slider-ready', '1');
		slider.setAttribute('aria-live', auto ? 'off' : 'polite');
		slider.style.setProperty('--vbRespSlider-transitionSpeed', speed + 'ms');
		initImageAverageHeight(slider, container);

		for (var i = 0; i < slideCount; i++)
		{
			slides[i].id = namespace + '-slide-' + i;
			slides[i].setAttribute('aria-hidden', i === 0 ? 'false' : 'true');
			setActiveClass(slides[i], 'vbRespSlider-slide--active', i === 0);
		}

		slider.classList.add('vbRespSlider--ready');

		var prev = createButton('vbRespSlider-nav vbRespSlider-nav--prev', 'Previous slide');
		var next = createButton('vbRespSlider-nav vbRespSlider-nav--next', 'Next slide');
		var dotList = document.createElement('ol');
		dotList.className = 'vbRespSlider-dots';
		dotList.setAttribute('aria-label', 'Slider position');

		for (i = 0; i < slideCount; i++)
		{
			var dotItem = document.createElement('li');
			var dot = createButton('vbRespSlider-dot', 'Show slide ' + (i + 1) + ' of ' + slideCount);

			dot.setAttribute('aria-controls', slides[i].id);
			dot.setAttribute('data-slide-index', i);
			dotItem.appendChild(dot);
			dotList.appendChild(dotItem);
			dots.push(dot);
		}

		container.appendChild(prev);
		container.appendChild(next);
		container.appendChild(dotList);

		function stop()
		{
			if (timer)
			{
				window.clearInterval(timer);
				timer = 0;
			}
		}

		function start()
		{
			if (!auto || paused || document.hidden)
			{
				return;
			}

			stop();
			timer = window.setInterval(function ()
			{
				goTo(index + 1, false);
			}, timeout);
		}

		function restart()
		{
			stop();
			start();
		}

		function goTo(nextIndex, userAction)
		{
			nextIndex = (nextIndex + slideCount) % slideCount;

			if (nextIndex === index)
			{
				return;
			}

			setActiveClass(slides[index], 'vbRespSlider-slide--active', false);
			slides[index].setAttribute('aria-hidden', 'true');
			dots[index].removeAttribute('aria-current');

			index = nextIndex;

			setActiveClass(slides[index], 'vbRespSlider-slide--active', true);
			slides[index].setAttribute('aria-hidden', 'false');
			dots[index].setAttribute('aria-current', 'true');

			if (userAction)
			{
				restart();
			}
		}

		function pauseSlider()
		{
			if (!pause)
			{
				return;
			}

			paused = true;
			stop();
		}

		function resumeSlider(event)
		{
			if (!pause || (event && event.relatedTarget && container.contains(event.relatedTarget)))
			{
				return;
			}

			paused = false;
			start();
		}

		dots[0].setAttribute('aria-current', 'true');

		prev.addEventListener('click', function ()
		{
			goTo(index - 1, true);
		});

		next.addEventListener('click', function ()
		{
			goTo(index + 1, true);
		});

		dotList.addEventListener('click', function (event)
		{
			var target = event.target;
			if (!target || target.getAttribute('data-slide-index') === null)
			{
				return;
			}

			goTo(dataInt(target, 'data-slide-index', 0, 0), true);
		});

		container.addEventListener('keydown', function (event)
		{
			var key = event.key || event.keyCode;

			if (key === 'ArrowLeft' || key === 37)
			{
				event.preventDefault();
				goTo(index - 1, true);
			}
			else if (key === 'ArrowRight' || key === 39)
			{
				event.preventDefault();
				goTo(index + 1, true);
			}
		});

		container.addEventListener('mouseenter', pauseSlider);
		container.addEventListener('mouseleave', resumeSlider);
		container.addEventListener('focusin', pauseSlider);
		container.addEventListener('focusout', resumeSlider);

		function swipeStart(point)
		{
			startX = point.clientX;
			startY = point.clientY;
		}

		function swipeEnd(point)
		{
			if (!startX && !startY)
			{
				return;
			}

			var diffX = point.clientX - startX;
			var diffY = point.clientY - startY;

			startX = 0;
			startY = 0;

			if (Math.abs(diffX) < swipeThreshold || Math.abs(diffX) < Math.abs(diffY) * 1.4)
			{
				return;
			}

			suppressClick = true;
			goTo(diffX < 0 ? index + 1 : index - 1, true);
			window.setTimeout(function ()
			{
				suppressClick = false;
			}, 350);
		}

		slider.addEventListener('click', function (event)
		{
			if (!suppressClick)
			{
				return;
			}

			event.preventDefault();
			event.stopPropagation();
			suppressClick = false;
		}, true);
		slider.addEventListener('dragstart', function (event)
		{
			event.preventDefault();
		});

		if (swipe && window.PointerEvent)
		{
			slider.addEventListener('pointerdown', function (event)
			{
				if (event.isPrimary !== false && event.button !== 2)
				{
					swipeStart(event);
				}
			});
			slider.addEventListener('pointerup', swipeEnd);
			slider.addEventListener('pointercancel', function ()
			{
				startX = 0;
				startY = 0;
			});
		}

		if (swipe)
		{
			slider.addEventListener('mousedown', function (event)
			{
				if (event.button === 0)
				{
					swipeStart(event);
				}
			});
			slider.addEventListener('mouseup', swipeEnd);
			slider.addEventListener('touchstart', function (event)
			{
				if (event.touches.length === 1)
				{
					swipeStart(event.touches[0]);
				}
			}, { passive: true });
			slider.addEventListener('touchend', function (event)
			{
				if (event.changedTouches.length)
				{
					swipeEnd(event.changedTouches[0]);
				}
			});
		}

		document.addEventListener('visibilitychange', function ()
		{
			if (document.hidden)
			{
				stop();
			}
			else
			{
				start();
			}
		});

		start();
	}

	onReady(function ()
	{
		var sliders = document.querySelectorAll('.vbRespSlider[data-vb-responsive-slider]');

		for (var i = 0; i < sliders.length; i++)
		{
			initSlider(sliders[i]);
		}
	});
})();
