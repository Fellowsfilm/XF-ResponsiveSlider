<?php

namespace VersoBit\ResponsiveSlider\SV\AdvancedBbCodesPack\BbCode\Tag;

class Slider extends XFCP_Slider
{
	/**
	 * @param array $tagChildren
	 * @param null|string|string[] $tagOption
	 * @param array $tag
	 * @param array $options
	 * @return string|\XF\PreEscaped
	 */
	public function render(array $tagChildren, $tagOption, array $tag, array $options)
	{
		if ($this->rendererType === 'emailHtml')
		{
			return parent::render($tagChildren, $tagOption, $tag, $options);
		}

		$tagOptions = $this->getTagOptions($tagOption, $options);
		$tagOptions = $this->parseTagOptions($tagOptions, $options);

		$containerId = $this->getUniqueContainerId($options);
		$slides = $this->getSlides($containerId, $tagChildren, $tagOptions, $tag, $options);
		if (!$slides)
		{
			return $this->renderer->renderUnparsedTag($tag, $options);
		}

		return $this->templater->renderTemplate('public:vbResponsiveSlider_sv_bbcode_slider', [
			'options' => $tagOptions,
			'slides' => $slides,
			'containerId' => $containerId,
		]);
	}
}
